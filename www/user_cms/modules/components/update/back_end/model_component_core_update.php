<?php
/**
 * Модуль автообновления User CMS.
 *
 * Источник обновлений — релизы GitHub. В релизе должны быть приложены:
 *   - manifest.json — описание версии, архива, файлов (sha256), миграций;
 *   - usercms-vX.Y.Z.zip — полный архив файлов движка (пути относительно ROOT_DIR);
 *   - delta-vX.Y.Z-from-vA.B.C.zip (необязательно) — только изменённые файлы.
 *
 * Состояние установки, журнал и резервные копии хранятся в ROOT_DIR/temp/updates.
 * Данные конкретной установки и служебные файлы (config.ini, db.sqlite, uploads, temp, themes,
 * mcp.php, mcp_pass.php, install.php) в манифест и delta не входят и при обновлении не затрагиваются.
 * Полный архив может содержать install.php и config.ini для установки на чистый сайт;
 * обновлятор пропускает эти два файла.
 */
class model_component_core_update extends model {

	const MANIFEST_SCHEMA = 1;
	const MANIFEST_PRODUCT = 'usercms';
	const BACKUPS_TO_KEEP = 5;
	const LOCK_FILE = 'update.lock';

	/** @var array|null */
	private $state = null;

	/** @var resource|null */
	private $lockHandle = null;

	// ------------------------------------------------------------------
	// Настройки и окружение
	// ------------------------------------------------------------------

	private function getSetting($key, $default) {
		static $settings = null;
		if ($settings === null) {
			$conf = $this->get_component_config('update');
			$settings = is_array($conf) ? $conf : array();
		}
		return (isset($settings[$key]) && trim((string)$settings[$key]) !== '') ? trim((string)$settings[$key]) : $default;
	}

	public function getRepository() {
		return $this->getSetting('github_repo', 'unibix/userCMS');
	}

	public function getApiBase() {
		return rtrim($this->getSetting('github_api', 'https://api.github.com'), '/');
	}

	public function getEdition() {
		return defined('USER_CMS_EDITION') ? USER_CMS_EDITION : '';
	}

	public function getCurrentVersion() {
		$state = $this->loadState();
		if (!empty($state['version'])) {
			return (string)$state['version'];
		}
		return defined('USER_CMS_VERSION') ? USER_CMS_VERSION : '0.0.0';
	}

	public function getUpdatesDir() {
		return ROOT_DIR . '/temp/updates';
	}

	private function getStatePath() {
		return $this->getUpdatesDir() . '/state.json';
	}

	private function getLogPath() {
		return $this->getUpdatesDir() . '/update.log';
	}

	private function getDownloadsDir() {
		return $this->getUpdatesDir() . '/downloads';
	}

	private function getExtractRoot() {
		return $this->getUpdatesDir() . '/extract';
	}

	private function getBackupsDir() {
		return $this->getUpdatesDir() . '/backups';
	}

	private function rootDir() {
		return rtrim(str_replace('\\', '/', ROOT_DIR), '/');
	}

	private function ensureDir($dir) {
		if (!is_dir($dir)) {
			if (!@mkdir($dir, 0777, true) && !is_dir($dir)) {
				throw new RuntimeException('Не удалось создать каталог: ' . $dir);
			}
		}
	}

	private function ensureStorage() {
		$dir = $this->getUpdatesDir();
		$this->ensureDir($dir);
		$this->ensureDir($this->getDownloadsDir());
		$this->ensureDir($this->getExtractRoot());
		$this->ensureDir($this->getBackupsDir());
		// Закрываем прямой HTTP-доступ к файлам обновления (Apache). Для nginx нужен запрет в конфиге.
		$htaccess = $dir . '/.htaccess';
		if (!is_file($htaccess)) {
			@file_put_contents($htaccess, "<IfModule mod_authz_core.c>\n    Require all denied\n</IfModule>\n<IfModule !mod_authz_core.c>\n    Order allow,deny\n    Deny from all\n</IfModule>\n");
		}
	}

	// ------------------------------------------------------------------
	// Журнал
	// ------------------------------------------------------------------

	public function log($message) {
		try {
			$dir = $this->getUpdatesDir();
			if (!is_dir($dir)) {
				@mkdir($dir, 0777, true);
			}
			$path = $this->getLogPath();
			if (is_file($path) && filesize($path) > 1048576) {
				@rename($path, $path . '.1');
			}
			@file_put_contents($path, '[' . date('Y-m-d H:i:s') . '] ' . $message . "\n", FILE_APPEND);
		} catch (Exception $e) {
			// журнал не должен ломать обновление
		}
	}

	public function readLogTail($lines = 60) {
		$path = $this->getLogPath();
		if (!is_file($path)) {
			return '';
		}
		$content = (string)@file_get_contents($path);
		$rows = preg_split('/\r\n|\r|\n/', trim($content));
		if (!is_array($rows)) {
			return '';
		}
		if (count($rows) > $lines) {
			$rows = array_slice($rows, -$lines);
		}
		return implode("\n", $rows);
	}

	// ------------------------------------------------------------------
	// Состояние установки
	// ------------------------------------------------------------------

	private function defaultState() {
		return array(
			'version' => '',
			'bootstrapped' => false,
			'files' => array(),
			'preserve_if_modified' => array(),
			'preserve_always' => array(),
			'applied_migrations' => array(),
			'updated_at' => null,
			'last_check' => null,
			'last_result' => null,
		);
	}

	public function loadState() {
		if ($this->state !== null) {
			return $this->state;
		}
		$state = $this->defaultState();
		$path = $this->getStatePath();
		if (is_file($path)) {
			$raw = @file_get_contents($path);
			$data = ($raw === false) ? null : json_decode($raw, true);
			if (is_array($data)) {
				foreach ($state as $key => $value) {
					if (array_key_exists($key, $data)) {
						$state[$key] = $data[$key];
					}
				}
				if (!is_array($state['files'])) {
					$state['files'] = array();
				}
				if (!is_array($state['preserve_if_modified'])) {
					$state['preserve_if_modified'] = array();
				}
				if (!is_array($state['preserve_always'])) {
					$state['preserve_always'] = array();
				}
				if (!is_array($state['applied_migrations'])) {
					$state['applied_migrations'] = array();
				}
				$state['version'] = (string)$state['version'];
				$state['bootstrapped'] = (bool)$state['bootstrapped'];
			} else {
				// Повреждённый файл сохраняем для разбора и начинаем с пустого состояния.
				@rename($path, $path . '.corrupt-' . date('Ymd-His'));
				$this->log('Файл состояния обновлений повреждён — переименован в резервную копию.');
			}
		}
		$this->state = $state;
		return $state;
	}

	public function saveState() {
		$state = $this->loadState();
		$this->ensureDir($this->getUpdatesDir());
		$json = json_encode($state, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		if ($json === false) {
			throw new RuntimeException('Не удалось сериализовать состояние обновлений: ' . json_last_error_msg());
		}
		$path = $this->getStatePath();
		$tmp = $path . '.tmp';
		if (@file_put_contents($tmp, $json . "\n") === false) {
			throw new RuntimeException('Не удалось записать файл состояния: ' . $path);
		}
		if (!@rename($tmp, $path)) {
			@unlink($path);
			if (!@rename($tmp, $path)) {
				@unlink($tmp);
				throw new RuntimeException('Не удалось сохранить файл состояния: ' . $path);
			}
		}
	}

	public function getLastResult() {
		$state = $this->loadState();
		return isset($state['last_result']) && is_array($state['last_result']) ? $state['last_result'] : null;
	}

	/**
	 * Состояние для вывода в интерфейсе (без служебного большого поля last_result.release.manifest).
	 */
	public function getStateSummary() {
		$state = $this->loadState();
		$result = isset($state['last_result']) && is_array($state['last_result']) ? $state['last_result'] : null;
		$release = null;
		if ($result && !empty($result['release']) && is_array($result['release'])) {
			$rels = $result['release'];
			$manifest = isset($rels['manifest']) && is_array($rels['manifest']) ? $rels['manifest'] : array();
			$release = array(
				'version' => isset($rels['version']) ? $rels['version'] : '',
				'tag' => isset($rels['tag']) ? $rels['tag'] : '',
				'name' => isset($rels['name']) ? $rels['name'] : '',
				'html_url' => isset($rels['html_url']) ? $rels['html_url'] : null,
				'published_at' => isset($rels['published_at']) ? $rels['published_at'] : null,
				'notes' => isset($rels['notes']) ? $rels['notes'] : '',
				'archive_name' => isset($manifest['archive']['name']) ? $manifest['archive']['name'] : '',
				'archive_size' => isset($manifest['archive']['size']) ? (int)$manifest['archive']['size'] : 0,
				'has_delta' => !empty($manifest['delta']),
				'delta' => !empty($manifest['delta']) ? $manifest['delta'] : null,
				'files_count' => isset($manifest['files']) && is_array($manifest['files']) ? count($manifest['files']) : 0,
				'migrations_count' => isset($manifest['migrations']) && is_array($manifest['migrations']) ? count($manifest['migrations']) : 0,
			);
			if ($release['delta'] !== null) {
				$deltaOut = array();
				if (isset($release['delta']['from_version'])) {
					$deltaOut['from_version'] = $release['delta']['from_version'];
				}
				if (isset($release['delta']['name'])) {
					$deltaOut['name'] = $release['delta']['name'];
				}
				if (isset($release['delta']['size'])) {
					$deltaOut['size'] = (int)$release['delta']['size'];
				}
				$release['delta'] = $deltaOut;
			}
		}
		return array(
			'version' => $this->getCurrentVersion(),
			'bootstrapped' => !empty($state['bootstrapped']),
			'updated_at' => isset($state['updated_at']) ? $state['updated_at'] : null,
			'last_check' => isset($state['last_check']) ? $state['last_check'] : null,
			'checked' => !empty($state['last_check']),
			'available' => $result ? !empty($result['available']) : false,
			'error' => $result && !empty($result['error']) ? $result['error'] : null,
			'message' => $result && !empty($result['message']) ? $result['message'] : '',
			'latest_version' => $result && !empty($result['latest_version']) ? $result['latest_version'] : null,
			'release' => $release,
		);
	}

	/**
	 * Предварительный план обновления по последнему проверенному релизу (для интерфейса).
	 */
	public function getPreview() {
		$state = $this->loadState();
		$result = isset($state['last_result']) && is_array($state['last_result']) ? $state['last_result'] : null;
		if (!$result || empty($result['available']) || empty($result['release']['manifest'])) {
			return null;
		}
		return $this->buildPlan($result['release']['manifest'], $state);
	}

	// ------------------------------------------------------------------
	// Статус для боковой панели админки
	// ------------------------------------------------------------------

	/**
	 * Статус обновлений для блока в боковой панели админки.
	 *
	 * Обращается к GitHub не чаще одного раза в $interval секунд (по умолчанию — раз в сутки);
	 * в остальное время отдаёт сохранённый результат последней проверки.
	 * Исключения не выбрасывает — возвращает массив для JSON-ответа.
	 */
	public function getSidebarStatus($interval = 86400) {
		$interval = (int)$interval;
		$current = $this->getCurrentVersion();
		try {
			$this->ensureStorage();
		} catch (Exception $e) {
			$msg = 'Не удалось подготовить каталог обновлений: ' . $e->getMessage();
			$this->log($msg);
			return array(
				'current' => $current,
				'available' => false,
				'latest_version' => null,
				'checked_at' => null,
				'error' => $msg,
				'checking' => false,
			);
		}
		if ($this->isCheckFresh($interval)) {
			return $this->buildSidebarStatus($this->loadState());
		}
		if (!$this->acquireLock()) {
			// Проверка или установка уже идут в другом запросе — отдаём то, что есть.
			$state = $this->loadState();
			$payload = $this->buildSidebarStatus($state);
			$hasResult = isset($state['last_result']) && is_array($state['last_result']);
			$payload['checking'] = !$hasResult;
			return $payload;
		}
		try {
			// Под блокировкой перечитываем состояние: другой запрос мог уже выполнить проверку.
			$this->state = null;
			$state = $this->loadState();
			if (!$this->isCheckFresh($interval, $state)) {
				$this->performCheck();
				$this->state = null;
				$state = $this->loadState();
			}
		} catch (Exception $e) {
			$msg = 'Не удалось проверить обновления: ' . $e->getMessage();
			$this->log($msg);
			try {
				$this->finishCheck($this->buildErrorResult($current, $msg), $msg);
			} catch (Exception $e2) {
				// сохранение результата не должно ломать ответ
			}
			$this->state = null;
			$state = $this->loadState();
		} finally {
			$this->releaseLock();
		}
		$payload = $this->buildSidebarStatus($state);
		$payload['checking'] = false;
		return $payload;
	}

	private function isCheckFresh($interval, $state = null) {
		if ($state === null) {
			$state = $this->loadState();
		}
		if (empty($state['last_check']) || empty($state['last_result'])) {
			return false;
		}
		$ts = strtotime((string)$state['last_check']);
		if ($ts === false) {
			return false;
		}
		$age = time() - $ts;
		return $age >= 0 && $age < max(0, (int)$interval);
	}

	private function buildSidebarStatus($state) {
		$current = $this->getCurrentVersion();
		$result = isset($state['last_result']) && is_array($state['last_result']) ? $state['last_result'] : null;
		$error = null;
		$latest = null;
		if ($result) {
			if (!empty($result['error'])) {
				$error = (string)$result['error'];
			}
			if (!empty($result['latest_version'])) {
				$latest = (string)$result['latest_version'];
			}
		}
		$available = false;
		if ($error === null && $latest !== null && $this->isValidVersion($latest) && $this->isValidVersion($current) && version_compare($latest, $current, '>')) {
			$available = true;
		}
		return array(
			'current' => $current,
			'available' => $available,
			'latest_version' => $latest,
			'checked_at' => isset($state['last_check']) ? $state['last_check'] : null,
			'error' => $error,
			'checking' => false,
		);
	}

	// ------------------------------------------------------------------
	// Проверка обновлений
	// ------------------------------------------------------------------

	private function normalizeVersion($tag) {
		return ltrim((string)$tag, 'vV');
	}

	private function isValidVersion($version) {
		return (bool)preg_match('/^\d+\.\d+\.\d+(?:[-+][0-9A-Za-z.-]+)?$/', (string)$version);
	}

	private function buildErrorResult($current, $message) {
		return array(
			'checked_at' => date('c'),
			'current' => $current,
			'available' => false,
			'error' => $message,
			'message' => '',
			'latest_version' => null,
			'release' => null,
		);
	}

	public function checkForUpdates() {
		$current = $this->getCurrentVersion();
		try {
			$this->ensureStorage();
		} catch (Exception $e) {
			$msg = 'Не удалось подготовить каталог обновлений: ' . $e->getMessage();
			$this->log($msg);
			return $this->buildErrorResult($current, $msg);
		}
		if ($this->lockHandle === null && !$this->acquireLock()) {
			return $this->buildErrorResult($current, 'Проверка обновлений уже выполняется другим процессом. Попробуйте позже.');
		}
		try {
			// После получения блокировки перечитываем состояние.
			$this->state = null;
			return $this->performCheck();
		} finally {
			$this->releaseLock();
		}
	}

	private function performCheck() {
		$current = $this->getCurrentVersion();
		$state = $this->loadState();
		$result = array(
			'checked_at' => date('c'),
			'current' => $current,
			'available' => false,
			'error' => null,
			'message' => '',
			'latest_version' => null,
			'release' => null,
		);
		$repo = $this->getRepository();
		$log = 'Проверка обновлений: текущая версия ' . $current . ', репозиторий ' . $repo;
		$this->log($log);
		if (!preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', $repo)) {
			return $this->finishCheck($result, 'Некорректный github_repo в component.ini: ' . $repo);
		}
		if (!function_exists('curl_init') && !ini_get('allow_url_fopen')) {
			return $this->finishCheck($result, 'Для проверки обновлений нужно расширение PHP curl или включённый allow_url_fopen.');
		}
		$url = $this->getApiBase() . '/repos/' . $repo . '/releases?per_page=30';
		$resp = $this->httpGet($url, array('Accept: application/vnd.github+json'));
		if (!$resp['ok']) {
			return $this->finishCheck($result, 'Не удалось получить список релизов: ' . $resp['error']);
		}
		if ((int)$resp['status'] !== 200) {
			$msg = 'GitHub API вернул HTTP ' . (int)$resp['status'];
			if (in_array((int)$resp['status'], array(403, 429), true) && isset($resp['headers']['x-ratelimit-remaining']) && (string)$resp['headers']['x-ratelimit-remaining'] === '0') {
				$msg .= '. Превышен лимит запросов GitHub API';
				if (!empty($resp['headers']['x-ratelimit-reset'])) {
					$msg .= ', повторите после ' . date('Y-m-d H:i:s', (int)$resp['headers']['x-ratelimit-reset']);
				}
			} elseif ((int)$resp['status'] === 404) {
				$msg .= '. Репозиторий не найден или закрыт.';
			}
			return $this->finishCheck($result, $msg);
		}
		$releases = json_decode($resp['body'], true);
		if (!is_array($releases)) {
			return $this->finishCheck($result, 'Некорректный ответ GitHub API (ожидался JSON-массив релизов).');
		}

		// Стабильные релизы (без draft/prerelease) с корректной semver-версией тега.
		$stable = array();
		foreach ($releases as $rel) {
			if (!is_array($rel) || !empty($rel['draft']) || !empty($rel['prerelease'])) {
				continue;
			}
			$tag = isset($rel['tag_name']) ? (string)$rel['tag_name'] : '';
			$ver = $this->normalizeVersion($tag);
			if (!$this->isValidVersion($ver)) {
				continue;
			}
			$stable[$ver] = $rel;
		}
		if (!count($stable)) {
			return $this->finishCheck($result, 'В репозитории не найдено стабильных релизов.');
		}
		uksort($stable, function ($a, $b) {
			return version_compare($b, $a);
		});
		$versions = array_keys($stable);
		$latestVersion = $versions[0];
		$result['latest_version'] = $latestVersion;

		if (version_compare($latestVersion, $current, '<=')) {
			$result['message'] = 'Установлена последняя версия (' . $current . ')';
			$this->log('Обновлений нет: установлена версия ' . $current . ', последний релиз ' . $latestVersion);
			return $this->finishCheck($result, null);
		}

		$rel = $stable[$latestVersion];
		$tag = isset($rel['tag_name']) ? (string)$rel['tag_name'] : ('v' . $latestVersion);
		$assets = isset($rel['assets']) && is_array($rel['assets']) ? $rel['assets'] : array();
		$assetUrls = array();
		foreach ($assets as $asset) {
			if (!is_array($asset) || empty($asset['name']) || empty($asset['browser_download_url'])) {
				continue;
			}
			$assetUrls[(string)$asset['name']] = (string)$asset['browser_download_url'];
		}
		if (!isset($assetUrls['manifest.json'])) {
			return $this->finishCheck($result, 'В последнем релизе ' . $tag . ' нет manifest.json — автоматическое обновление невозможно. Опубликуйте релиз через CI (тег vX.Y.Z).');
		}
		if (!$this->isAllowedUrl($assetUrls['manifest.json'])) {
			return $this->finishCheck($result, 'Недопустимый URL манифеста в релизе ' . $tag . '.');
		}
		$mresp = $this->httpGet($assetUrls['manifest.json'], array('Accept: application/json, application/octet-stream'));
		if (!$mresp['ok'] || (int)$mresp['status'] !== 200) {
			return $this->finishCheck($result, 'Не удалось скачать manifest.json из релиза ' . $tag . ': ' . ($mresp['ok'] ? 'HTTP ' . (int)$mresp['status'] : $mresp['error']));
		}
		$manifest = json_decode($mresp['body'], true);
		$manifestError = $this->validateManifest($manifest, $latestVersion);
		if ($manifestError !== null) {
			return $this->finishCheck($result, 'Некорректный manifest.json в релизе ' . $tag . ': ' . $manifestError);
		}
		$archiveName = (string)$manifest['archive']['name'];
		if (!isset($assetUrls[$archiveName])) {
			return $this->finishCheck($result, 'В релизе ' . $tag . ' отсутствует архив ' . $archiveName . '.');
		}
		if (!$this->isAllowedUrl($assetUrls[$archiveName])) {
			return $this->finishCheck($result, 'Недопустимый URL архива обновления в релизе ' . $tag . '.');
		}
		$deltaUrl = null;
		if (!empty($manifest['delta']) && isset($assetUrls[$manifest['delta']['name']]) && $this->isAllowedUrl($assetUrls[$manifest['delta']['name']])) {
			$deltaUrl = $assetUrls[$manifest['delta']['name']];
		}

		$result['available'] = true;
		$result['message'] = 'Доступно обновление ' . $latestVersion;
		$result['release'] = array(
			'version' => $latestVersion,
			'tag' => $tag,
			'name' => isset($rel['name']) ? (string)$rel['name'] : ('User CMS ' . $latestVersion),
			'html_url' => isset($rel['html_url']) ? (string)$rel['html_url'] : null,
			'published_at' => isset($rel['published_at']) ? (string)$rel['published_at'] : null,
			'notes' => isset($rel['body']) ? (string)$rel['body'] : '',
			'archive_url' => $assetUrls[$archiveName],
			'delta_url' => $deltaUrl,
			'manifest' => $manifest,
		);
		$this->log('Доступно обновление ' . $latestVersion . ' (архив ' . $archiveName . ', delta ' . ($deltaUrl !== null ? 'есть' : 'нет') . ')');
		return $this->finishCheck($result, null);
	}

	private function finishCheck($result, $error) {
		$result['error'] = $error;
		if ($error !== null) {
			$result['available'] = false;
			$result['release'] = null;
			$result['message'] = '';
			$this->log('Ошибка проверки обновлений: ' . $error);
		}
		$state = $this->loadState();
		$state['last_check'] = $result['checked_at'];
		$state['last_result'] = $result;
		$this->state = $state;
		try {
			$this->saveState();
		} catch (Exception $e) {
			$this->log('Не удалось сохранить результат проверки: ' . $e->getMessage());
		}
		return $result;
	}

	private function validateManifest($manifest, $expectedVersion) {
		if (!is_array($manifest)) {
			return 'manifest.json не является JSON-объектом';
		}
		if (!isset($manifest['schema']) || (int)$manifest['schema'] !== self::MANIFEST_SCHEMA) {
			return 'неподдерживаемая версия схемы манифеста';
		}
		if (!isset($manifest['product']) || $manifest['product'] !== self::MANIFEST_PRODUCT) {
			return 'манифест не относится к User CMS';
		}
		if (empty($manifest['version']) || !$this->isValidVersion((string)$manifest['version'])) {
			return 'некорректная версия в манифесте';
		}
		if ($expectedVersion !== '' && $this->normalizeVersion($manifest['version']) !== $expectedVersion) {
			return 'версия манифеста не совпадает с тегом релиза';
		}
		if ($this->getEdition() !== '' && (!isset($manifest['edition']) || $manifest['edition'] !== $this->getEdition())) {
			return 'релиз предназначен для сборки ' . (isset($manifest['edition']) ? $manifest['edition'] : '?') . ', установлена сборка ' . $this->getEdition();
		}
		if (!empty($manifest['min_php']) && version_compare(PHP_VERSION, (string)$manifest['min_php'], '<')) {
			return 'для обновления требуется PHP ' . $manifest['min_php'] . ' или новее (установлен ' . PHP_VERSION . ')';
		}
		if (empty($manifest['archive']) || !is_array($manifest['archive'])) {
			return 'в манифесте отсутствует описание архива';
		}
		if (!preg_match('/^[A-Za-z0-9._-]+\.zip$/', (string)$manifest['archive']['name']) || strpos((string)$manifest['archive']['name'], '..') !== false) {
			return 'недопустимое имя архива в манифесте';
		}
		if (!preg_match('/^[0-9a-f]{64}$/', (string)$manifest['archive']['sha256'])) {
			return 'некорректная контрольная сумма архива в манифесте';
		}
		if (empty($manifest['files']) || !is_array($manifest['files'])) {
			return 'в манифесте отсутствует список файлов';
		}
		foreach ($manifest['files'] as $path => $info) {
			if (!is_string($path) || $this->sanitizeRelativePath($path) !== $path) {
				return 'недопустимый путь в манифесте: ' . $path;
			}
			if ($this->isExcludedPath($path) || $this->isHiddenPath($path)) {
				return 'манифест пытается обновить защищённый путь: ' . $path;
			}
			if (!is_array($info) || empty($info['sha256']) || !preg_match('/^[0-9a-f]{64}$/', (string)$info['sha256'])) {
				return 'некорректная контрольная сумма файла в манифесте: ' . $path;
			}
		}
		if (isset($manifest['preserve_if_modified']) && !is_array($manifest['preserve_if_modified'])) {
			return 'некорректный список preserve_if_modified';
		}
		if (isset($manifest['preserve_always'])) {
			if (!is_array($manifest['preserve_always'])) {
				return 'некорректный список preserve_always';
			}
			foreach ($manifest['preserve_always'] as $path) {
				if (!is_string($path) || $this->sanitizeRelativePath($path) !== $path) {
					return 'недопустимый путь в preserve_always: ' . (is_string($path) ? $path : '?');
				}
			}
		}
		if (isset($manifest['migrations']) && is_array($manifest['migrations'])) {
			foreach ($manifest['migrations'] as $migration) {
				if (!is_array($migration) || empty($migration['id']) || empty($migration['file'])) {
					return 'некорректная запись о миграции в манифесте';
				}
				if (!preg_match('/^[A-Za-z0-9_.-]+$/', (string)$migration['id'])) {
					return 'недопустимый идентификатор миграции: ' . $migration['id'];
				}
				if (!isset($manifest['files'][$migration['file']])) {
					return 'файл миграции отсутствует в списке файлов: ' . $migration['file'];
				}
			}
		} elseif (isset($manifest['migrations'])) {
			return 'некорректный список миграций';
		}
		if (!empty($manifest['delta'])) {
			$delta = $manifest['delta'];
			if (!is_array($delta) || empty($delta['from_version']) || empty($delta['name']) || empty($delta['sha256'])) {
				return 'некорректное описание delta-архива';
			}
			if (!preg_match('/^[A-Za-z0-9._-]+\.zip$/', (string)$delta['name']) || strpos((string)$delta['name'], '..') !== false) {
				return 'недопустимое имя delta-архива';
			}
			if (!preg_match('/^[0-9a-f]{64}$/', (string)$delta['sha256'])) {
				return 'некорректная контрольная сумма delta-архива';
			}
			if (!$this->isValidVersion($this->normalizeVersion($delta['from_version']))) {
				return 'некорректная версия источника delta-архива';
			}
		}
		return null;
	}

	private function sanitizeRelativePath($path) {
		$path = str_replace('\\', '/', (string)$path);
		if ($path === '' || strpos($path, "\0") !== false || $path[0] === '/') {
			return null;
		}
		if (preg_match('#^[A-Za-z]:#', $path)) {
			return null;
		}
		$segments = explode('/', $path);
		foreach ($segments as $segment) {
			if ($segment === '' || $segment === '.' || $segment === '..') {
				return null;
			}
		}
		return $path;
	}

	private function isExcludedPath($relative) {
		$exact = array('config.ini', 'db.sqlite', 'install.php', 'mcp_pass.php', 'user_cms/install.php_');
		if (in_array($relative, $exact, true)) {
			return true;
		}
		foreach (array('uploads/', 'temp/', 'themes/') as $prefix) {
			if (strpos($relative, $prefix) === 0) {
				return true;
			}
		}
		return false;
	}

	private function isHiddenPath($relative) {
		if ($relative === '.htaccess') {
			return false;
		}
		$base = basename($relative);
		return ($base !== '' && $base[0] === '.') || $base === 'Thumbs.db';
	}

	private function isAllowedUrl($url) {
		$parts = @parse_url($url);
		if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
			return false;
		}
		$scheme = strtolower($parts['scheme']);
		if ($scheme === 'https') {
			return true;
		}
		if ($scheme === 'http') {
			$host = strtolower($parts['host']);
			return in_array($host, array('localhost', '127.0.0.1', '::1', '[::1]'), true);
		}
		return false;
	}

	// ------------------------------------------------------------------
	// Сеть (переопределяется в тестах)
	// ------------------------------------------------------------------

	protected function getProxyFromEnv($url) {
		$https = (strpos($url, 'https://') === 0);
		$vars = $https ? array('HTTPS_PROXY', 'https_proxy', 'ALL_PROXY', 'all_proxy') : array('HTTP_PROXY', 'http_proxy', 'ALL_PROXY', 'all_proxy');
		foreach ($vars as $var) {
			$value = getenv($var);
			if ($value !== false && trim($value) !== '') {
				return trim($value);
			}
		}
		return null;
	}

	/**
	 * @return array{ok:bool,status:int,body:string,headers:array,error:string}
	 */
	protected function httpGet($url, $headers = array(), $timeout = 30) {
		if (!$this->isAllowedUrl($url)) {
			return array('ok' => false, 'status' => 0, 'body' => '', 'headers' => array(), 'error' => 'Недопустимый URL: ' . $url);
		}
		$requestHeaders = array_merge(array('User-Agent: UserCMS-Updater/1.0'), $headers);
		$responseHeaders = array();
		if (function_exists('curl_init')) {
			$ch = curl_init($url);
			$opts = array(
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_MAXREDIRS => 5,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT => (int)$timeout,
				CURLOPT_HTTPHEADER => $requestHeaders,
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
			);
			$proxy = $this->getProxyFromEnv($url);
			if ($proxy !== null) {
				$opts[CURLOPT_PROXY] = $proxy;
			}
			$opts[CURLOPT_HEADERFUNCTION] = function ($ch, $headerLine) use (&$responseHeaders) {
				$len = strlen($headerLine);
				$parts = explode(':', $headerLine, 2);
				if (count($parts) === 2) {
					$responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
				}
				return $len;
			};
			curl_setopt_array($ch, $opts);
			$body = curl_exec($ch);
			$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
			$err = curl_error($ch);
			curl_close($ch);
			if ($body === false) {
				return array('ok' => false, 'status' => $status, 'body' => '', 'headers' => $responseHeaders, 'error' => $err !== '' ? $err : 'ошибка соединения');
			}
			return array('ok' => true, 'status' => $status, 'body' => $body, 'headers' => $responseHeaders, 'error' => '');
		}
		$context = stream_context_create(array(
			'http' => array(
				'method' => 'GET',
				'header' => implode("\r\n", $requestHeaders),
				'timeout' => (int)$timeout,
				'ignore_errors' => true,
				'follow_location' => 1,
				'max_redirects' => 5,
			),
			'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
		));
		$body = @file_get_contents($url, false, $context);
		$responseRawHeaders = isset($http_response_header) ? $http_response_header : array();
		$status = 0;
		foreach ($responseRawHeaders as $line) {
			if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $match)) {
				$status = (int)$match[1];
			}
			$parts = explode(':', $line, 2);
			if (count($parts) === 2) {
				$responseHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
			}
		}
		if ($body === false) {
			$lastError = error_get_last();
			return array('ok' => false, 'status' => $status, 'body' => '', 'headers' => $responseHeaders, 'error' => ($lastError && !empty($lastError['message'])) ? $lastError['message'] : 'ошибка соединения');
		}
		return array('ok' => true, 'status' => $status, 'body' => $body, 'headers' => $responseHeaders, 'error' => '');
	}

	/**
	 * @return array{ok:bool,error:string}
	 */
	protected function httpDownload($url, $destination, $timeout = 600) {
		if (!$this->isAllowedUrl($url)) {
			return array('ok' => false, 'error' => 'Недопустимый URL: ' . $url);
		}
		$dir = dirname($destination);
		if (!is_dir($dir)) {
			@mkdir($dir, 0777, true);
		}
		if (function_exists('curl_init')) {
			$fp = @fopen($destination, 'wb');
			if (!$fp) {
				return array('ok' => false, 'error' => 'Не удалось открыть файл для записи: ' . $destination);
			}
			$ch = curl_init($url);
			$opts = array(
				CURLOPT_FILE => $fp,
				CURLOPT_FOLLOWLOCATION => true,
				CURLOPT_MAXREDIRS => 5,
				CURLOPT_CONNECTTIMEOUT => 10,
				CURLOPT_TIMEOUT => (int)$timeout,
				CURLOPT_HTTPHEADER => array('User-Agent: UserCMS-Updater/1.0', 'Accept: application/octet-stream'),
				CURLOPT_SSL_VERIFYPEER => true,
				CURLOPT_SSL_VERIFYHOST => 2,
			);
			$proxy = $this->getProxyFromEnv($url);
			if ($proxy !== null) {
				$opts[CURLOPT_PROXY] = $proxy;
			}
			curl_setopt_array($ch, $opts);
			$ok = curl_exec($ch);
			$status = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
			$err = curl_error($ch);
			curl_close($ch);
			fclose($fp);
			if ($ok === false || $status < 200 || $status >= 300) {
				@unlink($destination);
				return array('ok' => false, 'error' => $err !== '' ? $err : ('HTTP ' . $status));
			}
			return array('ok' => true, 'error' => '');
		}
		$context = stream_context_create(array(
			'http' => array(
				'method' => 'GET',
				'header' => "User-Agent: UserCMS-Updater/1.0\r\nAccept: application/octet-stream",
				'timeout' => (int)$timeout,
				'follow_location' => 1,
				'max_redirects' => 5,
			),
			'ssl' => array('verify_peer' => true, 'verify_peer_name' => true),
		));
		$in = @fopen($url, 'rb', false, $context);
		if (!$in) {
			$lastError = error_get_last();
			return array('ok' => false, 'error' => ($lastError && !empty($lastError['message'])) ? $lastError['message'] : 'ошибка соединения');
		}
		$out = @fopen($destination, 'wb');
		if (!$out) {
			fclose($in);
			return array('ok' => false, 'error' => 'Не удалось открыть файл для записи: ' . $destination);
		}
		$copied = stream_copy_to_stream($in, $out);
		fclose($in);
		fclose($out);
		if ($copied === false) {
			@unlink($destination);
			return array('ok' => false, 'error' => 'Ошибка при скачивании файла');
		}
		return array('ok' => true, 'error' => '');
	}

	// ------------------------------------------------------------------
	// План и установка
	// ------------------------------------------------------------------

	/**
	 * Сравнивает манифест с локальными файлами и состоянием.
	 * Возвращает список файлов к записи/удалению, сохранённые локальные версии и миграции.
	 */
	public function buildPlan($manifest, $state = null) {
		if ($state === null) {
			$state = $this->loadState();
		}
		$root = $this->rootDir();
		$targetFiles = isset($manifest['files']) && is_array($manifest['files']) ? $manifest['files'] : array();
		$preserveList = isset($manifest['preserve_if_modified']) && is_array($manifest['preserve_if_modified']) ? $manifest['preserve_if_modified'] : array();
		$preserveAlways = isset($manifest['preserve_always']) && is_array($manifest['preserve_always']) ? $manifest['preserve_always'] : array();
		$stateFiles = isset($state['files']) && is_array($state['files']) ? $state['files'] : array();
		$hasBaseline = (!empty($state['version']) && count($stateFiles) > 0);
		$bootstrapped = !empty($state['bootstrapped']);
		$writes = array();
		$add = 0;
		$update = 0;
		$unchanged = 0;
		$preserved = array();
		$overwrittenLocal = array();
		foreach ($targetFiles as $rel => $info) {
			$targetSha = (string)$info['sha256'];
			$localPath = $root . '/' . $rel;
			$localExists = is_file($localPath);
			$localSha = $localExists ? @hash_file('sha256', $localPath) : null;
			if ($localExists && $localSha === $targetSha) {
				$unchanged++;
				continue;
			}
			$stateSha = isset($stateFiles[$rel]['sha256']) ? (string)$stateFiles[$rel]['sha256'] : null;
			$locallyChanged = false;
			if ($localExists) {
				if ($bootstrapped) {
					// Базовая версия не была зафиксирована по релизу: считаем локальный файл потенциально изменённым.
					$locallyChanged = true;
				} elseif ($hasBaseline) {
					$locallyChanged = ($stateSha === null) || ($localSha !== $stateSha);
				}
			}
			$isPreserve = in_array($rel, $preserveList, true);
			$isPreserveAlways = in_array($rel, $preserveAlways, true);
			if ($localExists && ($isPreserveAlways || ($isPreserve && $locallyChanged))) {
				$preserved[] = $rel;
				continue;
			}
			if ($localExists && $hasBaseline && !$bootstrapped && $locallyChanged) {
				$overwrittenLocal[] = $rel;
			}
			$writes[$rel] = $localExists ? 'update' : 'add';
			if ($localExists) {
				$update++;
			} else {
				$add++;
			}
		 }

		$delete = array();
		$keptRemoved = array();
		foreach ($stateFiles as $rel => $info) {
			if (isset($targetFiles[$rel]) || in_array($rel, $preserveAlways, true)) {
				continue;
			}
			$localPath = $root . '/' . $rel;
			if (!is_file($localPath)) {
				continue;
			}
			$localSha = @hash_file('sha256', $localPath);
			$stateSha = isset($info['sha256']) ? (string)$info['sha256'] : '';
			if ($localSha !== $stateSha) {
				// Файл удалён в новой версии, но локально изменён — оставляем как пользовательский.
				$keptRemoved[] = $rel;
				continue;
			}
			$delete[$rel] = true;
		}

		$pendingMigrations = array();
		$applied = isset($state['applied_migrations']) && is_array($state['applied_migrations']) ? $state['applied_migrations'] : array();
		$migrations = isset($manifest['migrations']) && is_array($manifest['migrations']) ? $manifest['migrations'] : array();
		foreach ($migrations as $migration) {
			if (!in_array($migration['id'], $applied, true)) {
				$pendingMigrations[] = $migration;
			}
		}

		return array(
			'writes' => $writes,
			'add' => $add,
			'update' => $update,
			'unchanged' => $unchanged,
			'delete' => $delete,
			'preserved' => $preserved,
			'overwritten_local' => $overwrittenLocal,
			'kept_removed' => $keptRemoved,
			'pending_migrations' => $pendingMigrations,
			'has_baseline' => $hasBaseline,
			'bootstrapped' => $bootstrapped,
		);
	}

	/**
	 * Фиксирует начальное состояние для установки, в которой ещё не было state.json.
	 * Снимок локальных хешей для файлов из манифеста; версия — текущая версия движка.
	 */
	private function bootstrapState($manifest, $state) {
		$root = $this->rootDir();
		$files = array();
		if (!empty($manifest['files']) && is_array($manifest['files'])) {
			foreach ($manifest['files'] as $rel => $info) {
				$localPath = $root . '/' . $rel;
				if (is_file($localPath)) {
					$files[$rel] = array(
						'sha256' => @hash_file('sha256', $localPath),
						'size' => (int)@filesize($localPath),
					);
				}
			}
		}
		$applied = array();
		if (!empty($manifest['migrations']) && is_array($manifest['migrations'])) {
			foreach ($manifest['migrations'] as $migration) {
				$localPath = $root . '/' . $migration['file'];
				if (is_file($localPath) && isset($manifest['files'][$migration['file']]) && @hash_file('sha256', $localPath) === (string)$manifest['files'][$migration['file']]['sha256']) {
					// Файл миграции уже есть в установке с тем же содержимым — считаем её выполненной.
					$applied[] = $migration['id'];
				}
			}
		}
		$state['version'] = $this->getCurrentVersion();
		$state['files'] = $files;
		$state['preserve_if_modified'] = isset($manifest['preserve_if_modified']) && is_array($manifest['preserve_if_modified']) ? $manifest['preserve_if_modified'] : array();
		$state['preserve_always'] = isset($manifest['preserve_always']) && is_array($manifest['preserve_always']) ? $manifest['preserve_always'] : array();
		$state['applied_migrations'] = $applied;
		$state['bootstrapped'] = true;
		$this->state = $state;
		$this->saveState();
		$this->log('Создано начальное состояние обновлений для версии ' . $state['version'] . ' (базовая версия ранее не фиксировалась)');
	}

	public function installUpdate($forceFull = false) {
		$this->log('Запуск установки обновления');
		if (!class_exists('ZipArchive')) {
			return array('ok' => false, 'error' => 'Для установки обновлений нужно расширение PHP zip (ZipArchive).');
		}
		try {
			$this->ensureStorage();
		} catch (Exception $e) {
			return array('ok' => false, 'error' => 'Не удалось подготовить каталог обновлений: ' . $e->getMessage());
		}
		if (!$this->acquireLock()) {
			return array('ok' => false, 'error' => 'Обновление уже выполняется другим процессом. Попробуйте позже.');
		}
		$runId = date('Ymd-His') . '-' . substr(md5(uniqid('', true)), 0, 6);
		$backupDir = $this->getBackupsDir() . '/' . $runId;
		$appliedWrites = array();
		$deleted = array();
		try {
			try {
				// После получения блокировки перечитываем состояние.
				$this->state = null;
				$state = $this->loadState();
				$lastResult = isset($state['last_result']) && is_array($state['last_result']) ? $state['last_result'] : null;
				if (!$lastResult || empty($lastResult['available']) || empty($lastResult['release']) || empty($lastResult['release']['manifest'])) {
					throw new RuntimeException('Нет данных о доступном обновлении. Сначала выполните проверку обновлений.');
				}
				$release = $lastResult['release'];
				$manifest = $release['manifest'];
				$targetVersion = (string)$manifest['version'];
				$manifestError = $this->validateManifest($manifest, $this->normalizeVersion($targetVersion));
				if ($manifestError !== null) {
					throw new RuntimeException('Некорректный манифест обновления: ' . $manifestError);
				}
				$current = $this->getCurrentVersion();
				if (version_compare($targetVersion, $current, '<=')) {
					throw new RuntimeException('Версия ' . $current . ' уже установлена — обновление не требуется.');
				}

				// Проверяем право на запись до любых изменений файлов.
				// is_writable() для каталогов ненадёжен на Windows, поэтому проверяем реальной записью.
				$this->ensureDir($backupDir);
				$probe = $backupDir . '/.write-test';
				if (@file_put_contents($probe, 'ok') === false) {
					throw new RuntimeException('Нет прав на запись в каталог обновлений (' . $backupDir . ').');
				}
				@unlink($probe);
				$rootProbe = $this->rootDir() . '/.usercms-update-write-test-' . getmypid() . '.tmp';
				if (@file_put_contents($rootProbe, 'ok') === false) {
					throw new RuntimeException('Нет прав на запись в корень сайта (' . $this->rootDir() . ').');
				}
				@unlink($rootProbe);

				if ($state['version'] === '') {
					$this->bootstrapState($manifest, $state);
					$state = $this->loadState();
				}
				$plan = $this->buildPlan($manifest, $state);
				$isDelta = false;
				if (!$forceFull && !empty($manifest['delta']) && !empty($release['delta_url']) && $state['version'] === $manifest['delta']['from_version'] && empty($state['bootstrapped'])) {
					$isDelta = true;
				}

				$prepared = null;
				if ($isDelta) {
					$prepared = $this->prepareExtract($manifest['delta'], (string)$release['delta_url'], true, $manifest, $plan['writes'], $runId);
					if (!$prepared['ok']) {
						$this->log('Не удалось использовать delta-архив (' . $prepared['error'] . ') — переключаюсь на полный архив.');
						$this->removeDir($this->getExtractRoot() . '/' . $runId . '-delta');
						$prepared = null;
						$isDelta = false;
					}
				}
				if ($prepared === null) {
					if (empty($release['archive_url'])) {
						throw new RuntimeException('В данных релиза отсутствует URL архива обновления.');
					}
					$prepared = $this->prepareExtract($manifest['archive'], (string)$release['archive_url'], false, $manifest, $plan['writes'], $runId);
					if (!$prepared['ok']) {
						throw new RuntimeException($prepared['error']);
					}
				}
				$extractDir = $prepared['extract_dir'];
				$root = $this->rootDir();

				// Совместимость со старыми установками: если mcp.php был с паролем в открытом виде,
				// переносим его в mcp_pass.php (MD5-хеш) до перезаписи mcp.php.
				$legacyMcpPassword = '';
				$mcpPassCreated = false;
				$mcpPassPath = $root . '/mcp_pass.php';
				if (isset($plan['writes']['mcp.php']) && !is_file($mcpPassPath) && is_file($root . '/mcp.php')) {
					$legacySource = @file_get_contents($root . '/mcp.php');
					if ($legacySource === false) {
						throw new RuntimeException('Не удалось прочитать mcp.php для переноса пароля MCP.');
					}
					$legacyMcpPassword = $this->extractLegacyMcpPassword($legacySource);
					if ($legacyMcpPassword !== '') {
						$this->writeMcpPassFile($mcpPassPath, $legacyMcpPassword);
						$mcpPassCreated = true;
						$this->log('Пароль MCP перенесён в mcp_pass.php в виде MD5-хеша.');
					}
				}

				// Резервные копии файлов, которые будут перезаписаны или удалены.
				foreach ($plan['writes'] as $rel => $type) {
					$target = $root . '/' . $rel;
					if (is_file($target)) {
						$this->backupFile($target, $backupDir . '/' . $rel, $rel === 'mcp.php');
					}
				}
				foreach (array_keys($plan['delete']) as $rel) {
					$target = $root . '/' . $rel;
					if (is_file($target)) {
						$this->backupFile($target, $backupDir . '/' . $rel, $rel === 'mcp.php');
					}
				}

				// Применяем файлы.
				foreach ($plan['writes'] as $rel => $type) {
					$target = $root . '/' . $rel;
					$existed = is_file($target);
					$source = $extractDir . '/' . $rel;
					if (!is_file($source)) {
						throw new RuntimeException('Отсутствует подготовленный файл: ' . $rel);
					}
					$this->writeFileReplacing($source, $target);
					$appliedWrites[] = array('rel' => $rel, 'existed' => $existed);
				}

				// Удаляем файлы, исключённые из новой версии (только неизменённые локально).
				foreach (array_keys($plan['delete']) as $rel) {
					$target = $root . '/' . $rel;
					if (is_file($target)) {
						if (!@unlink($target)) {
							throw new RuntimeException('Не удалось удалить файл: ' . $rel);
						}
						$deleted[$rel] = true;
					}
				}

				// Миграции
				$appliedMigrations = array();
				if (count($plan['pending_migrations']) > 0) {
					$dbFile = $root . '/db.sqlite';
					if (!is_file($dbFile)) {
						throw new RuntimeException('Файл базы данных не найден: ' . $dbFile);
					}
					$this->backupFile($dbFile, $backupDir . '/db.sqlite');
					$appliedMigrations = $this->applyMigrations($plan['pending_migrations']);
				}

				// Обновляем состояние.
				$state = $this->loadState();
				$state['version'] = $targetVersion;
				$state['files'] = array();
				foreach ($manifest['files'] as $rel => $info) {
					$sha = (string)$info['sha256'];
					$size = isset($info['size']) ? (int)$info['size'] : 0;
					if (in_array($rel, $plan['preserved'], true)) {
						// Сохранённый локальный файл: запоминаем фактический хеш, чтобы в следующих
						// обновлениях по-прежнему видеть локальное изменение.
						$localPath = $root . '/' . $rel;
						if (is_file($localPath)) {
							$sha = @hash_file('sha256', $localPath);
							$size = (int)@filesize($localPath);
						}
					}
					$state['files'][$rel] = array(
						'sha256' => $sha,
						'size' => $size,
					);
				}
				$state['preserve_if_modified'] = isset($manifest['preserve_if_modified']) && is_array($manifest['preserve_if_modified']) ? array_values($manifest['preserve_if_modified']) : array();
				$state['preserve_always'] = isset($manifest['preserve_always']) && is_array($manifest['preserve_always']) ? array_values($manifest['preserve_always']) : array();
				$state['applied_migrations'] = array_values(array_unique(array_merge($state['applied_migrations'], $appliedMigrations)));
				$state['bootstrapped'] = false;
				$state['updated_at'] = date('c');
				$state['last_result'] = array(
					'checked_at' => date('c'),
					'current' => $targetVersion,
					'available' => false,
					'error' => null,
					'message' => 'Установлена версия ' . $targetVersion,
					'latest_version' => $targetVersion,
					'release' => null,
				);
				$this->state = $state;
				$stateWarning = null;
				try {
					$this->saveState();
				} catch (Exception $saveError) {
					$stateWarning = 'Обновление установлено, но не удалось сохранить состояние: ' . $saveError->getMessage();
					$this->log('Предупреждение: ' . $stateWarning);
				}

				// Очистка временных файлов.
				$this->removeDir($extractDir);
				$this->removeDir($this->getExtractRoot() . '/' . $runId . '-delta');
				$this->removeDir($this->getExtractRoot() . '/' . $runId . '-full');
				@unlink($this->getDownloadsDir() . '/' . $runId . '-delta.zip');
				@unlink($this->getDownloadsDir() . '/' . $runId . '-full.zip');
				$this->cleanupOldBackups();

				$logMessage = 'Обновление установлено: ' . $current . ' -> ' . $targetVersion
					. ' (файлов записано: ' . count($plan['writes'])
					. ', удалено: ' . count($plan['delete'])
					. ', миграций: ' . count($appliedMigrations)
					. ', архив: ' . ($isDelta ? 'delta' : 'полный') . ')';
				$this->log($logMessage);

				return array(
					'ok' => true,
					'error' => null,
					'warning' => $stateWarning,
					'version' => $targetVersion,
					'previous_version' => $current,
					'archive' => $isDelta ? 'delta' : 'full',
					'files_written' => count($plan['writes']),
					'files_added' => $plan['add'],
					'files_updated' => $plan['update'],
					'files_deleted' => count($plan['delete']),
					'preserved' => array_values($plan['preserved']),
					'overwritten_local' => array_values($plan['overwritten_local']),
					'kept_removed' => array_values($plan['kept_removed']),
					'migrations' => $appliedMigrations,
					'backup_dir' => 'temp/updates/backups/' . $runId,
				);
			} catch (Exception $e) {
				$message = $e->getMessage();
				$this->log('Ошибка установки обновления: ' . $message);
				$rollbackErrors = $this->rollbackFiles($appliedWrites, $deleted, $backupDir);
				if ($legacyMcpPassword !== '' && is_file($root . '/mcp.php')) {
					$afterRollback = @file_get_contents($root . '/mcp.php');
					if ($afterRollback !== false && $this->hasLegacyMcpPasswordConstant($afterRollback)) {
						// Возвращаем старый mcp.php в рабочее состояние (пароль в открытом виде, как было до обновления),
						// а созданный для нового mcp.php хеш удаляем.
						$this->restoreLegacyMcpPassword($root . '/mcp.php', $legacyMcpPassword);
						if ($mcpPassCreated && is_file($mcpPassPath)) {
							@unlink($mcpPassPath);
						}
					}
				}
				$this->cleanupRunTemp($runId);
				$resultMessage = 'Ошибка установки обновления: ' . $message;
				if (count($rollbackErrors) > 0) {
					$resultMessage .= '. При откате возникли ошибки: ' . implode('; ', array_slice($rollbackErrors, 0, 5))
						. '. Резервная копия: temp/updates/backups/' . $runId;
				} else {
					$resultMessage .= '. Изменения файлов отменены (резервная копия: temp/updates/backups/' . $runId . ').';
				}
				$this->log($resultMessage);
				return array('ok' => false, 'error' => $resultMessage);
			}
		} finally {
			$this->releaseLock();
		}
	}

	private function rollbackFiles($appliedWrites, $deleted, $backupDir) {
		$errors = array();
		$root = $this->rootDir();
		foreach (array_reverse($appliedWrites) as $item) {
			$target = $root . '/' . $item['rel'];
			$backup = $backupDir . '/' . $item['rel'];
			try {
				if ($item['existed'] && is_file($backup)) {
					$this->writeFileReplacing($backup, $target);
				} elseif (!$item['existed'] && is_file($target)) {
					@unlink($target);
				}
			} catch (Exception $e) {
				$errors[] = $item['rel'] . ': ' . $e->getMessage();
			}
		}
		foreach (array_keys($deleted) as $rel) {
			$target = $root . '/' . $rel;
			$backup = $backupDir . '/' . $rel;
			try {
				if (is_file($backup)) {
					$this->writeFileReplacing($backup, $target);
				}
			} catch (Exception $e) {
				$errors[] = $rel . ': ' . $e->getMessage();
			}
		}
		return $errors;
	}

	private function cleanupRunTemp($runId) {
		$this->removeDir($this->getExtractRoot() . '/' . $runId . '-delta');
		$this->removeDir($this->getExtractRoot() . '/' . $runId . '-full');
		@unlink($this->getDownloadsDir() . '/' . $runId . '-delta.zip');
		@unlink($this->getDownloadsDir() . '/' . $runId . '-full.zip');
	}

	/**
	 * Скачивает архив, проверяет контрольную сумму, распаковывает и сверяет каждый файл с манифестом.
	 */
	private function prepareExtract($archiveInfo, $url, $isDelta, $manifest, $neededFiles, $runId) {
		$archivePath = $this->getDownloadsDir() . '/' . $runId . '-' . ($isDelta ? 'delta' : 'full') . '.zip';
		$this->log(($isDelta ? 'Скачивание delta-архива ' : 'Скачивание архива ') . $archiveInfo['name']);
		$download = $this->httpDownload($url, $archivePath, 600);
		if (!$download['ok']) {
			return array('ok' => false, 'error' => 'Не удалось скачать архив ' . $archiveInfo['name'] . ': ' . $download['error']);
		}
		$actualSha = @hash_file('sha256', $archivePath);
		if ($actualSha !== (string)$archiveInfo['sha256']) {
			@unlink($archivePath);
			return array('ok' => false, 'error' => 'контрольная сумма архива ' . $archiveInfo['name'] . ' не совпадает с манифестом');
		}
		$extractDir = $this->getExtractRoot() . '/' . $runId . ($isDelta ? '-delta' : '-full');
		if (is_dir($extractDir)) {
			$this->removeDir($extractDir);
		}
		$this->ensureDir($extractDir);
		$zip = new ZipArchive();
		$opened = $zip->open($archivePath);
		if ($opened !== true) {
			@unlink($archivePath);
			return array('ok' => false, 'error' => 'не удалось открыть архив ' . $archiveInfo['name'] . ' (код ' . $opened . ')');
		}
		$targetFiles = $manifest['files'];
		$seen = array();
		for ($i = 0; $i < $zip->numFiles; $i++) {
			$rawName = (string)$zip->getNameIndex($i);
			$normalized = str_replace('\\', '/', $rawName);
			if ($normalized === '' || substr($normalized, -1) === '/') {
				continue;
			}
			$name = $this->sanitizeRelativePath($normalized);
			if ($name === null) {
				$zip->close();
				@unlink($archivePath);
				return array('ok' => false, 'error' => 'архив содержит недопустимый путь: ' . $rawName);
			}
			// Полный релизный архив содержит установщик и config.ini, чтобы его можно было
			// распаковать на чистый сайт. В обновляемом сайте эти файлы не меняем.
			// В delta-архиве их быть не должно: там действует строгая сверка с манифестом.
			if (!$isDelta && ($name === 'install.php' || $name === 'config.ini')) {
				continue;
			}
			if (!isset($targetFiles[$name])) {
				$zip->close();
				@unlink($archivePath);
				return array('ok' => false, 'error' => 'архив содержит файл, отсутствующий в манифесте: ' . $name);
			}
			$dest = $extractDir . '/' . $name;
			$destDir = dirname($dest);
			if (!is_dir($destDir)) {
				$this->ensureDir($destDir);
			}
			$in = $zip->getStream($rawName);
			if (!$in) {
				$zip->close();
				@unlink($archivePath);
				return array('ok' => false, 'error' => 'не удалось прочитать из архива: ' . $name);
			}
			$out = @fopen($dest, 'wb');
			if (!$out) {
				fclose($in);
				$zip->close();
				@unlink($archivePath);
				return array('ok' => false, 'error' => 'не удалось записать подготовленный файл: ' . $name);
			}
			$copied = stream_copy_to_stream($in, $out);
			fclose($in);
			fclose($out);
			if ($copied === false) {
				$zip->close();
				@unlink($archivePath);
				return array('ok' => false, 'error' => 'ошибка распаковки файла: ' . $name);
			}
			if (@hash_file('sha256', $dest) !== (string)$targetFiles[$name]['sha256']) {
				$zip->close();
				@unlink($archivePath);
				return array('ok' => false, 'error' => 'файл ' . $name . ' не совпадает с манифестом');
			}
			$seen[$name] = true;
		}
		$zip->close();
		@unlink($archivePath);
		if ($isDelta) {
			$missing = array();
			foreach ($neededFiles as $rel => $type) {
				if (!isset($seen[$rel])) {
					$missing[] = $rel;
				}
			}
			if (count($missing) > 0) {
				return array('ok' => false, 'error' => 'delta-архив не содержит необходимых файлов: ' . implode(', ', array_slice($missing, 0, 5)));
			}
		} else {
			$missing = array();
			foreach ($targetFiles as $rel => $info) {
				if (!isset($seen[$rel])) {
					$missing[] = $rel;
				}
			}
			if (count($missing) > 0) {
				return array('ok' => false, 'error' => 'в полном архиве отсутствуют файлы из манифеста: ' . implode(', ', array_slice($missing, 0, 5)));
			}
		}
		return array('ok' => true, 'extract_dir' => $extractDir, 'archive_path' => $archivePath);
	}

	// ------------------------------------------------------------------
	// Миграции
	// ------------------------------------------------------------------

	private function applyMigrations($pending) {
		if (!count($pending)) {
			return array();
		}
		$dbFile = $this->rootDir() . '/db.sqlite';
		$pdo = new PDO('sqlite:' . $dbFile);
		$pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
		$applied = array();
		$pdo->beginTransaction();
		try {
			foreach ($pending as $migration) {
				$path = $this->rootDir() . '/' . $migration['file'];
				$sql = @file_get_contents($path);
				if ($sql === false) {
					throw new RuntimeException('не удалось прочитать файл миграции: ' . $migration['file']);
				}
				foreach ($this->splitSql($sql) as $statement) {
					$statement = trim($statement);
					if ($statement === '') {
						continue;
					}
					$pdo->exec($statement);
				}
				$applied[] = $migration['id'];
				$this->log('Выполнена миграция: ' . $migration['id']);
			}
			$pdo->commit();
		} catch (Exception $e) {
			if ($pdo->inTransaction()) {
				$pdo->rollBack();
			}
			$pdo = null;
			throw new RuntimeException('ошибка миграции: ' . $e->getMessage());
		}
		$pdo = null;
		return $applied;
	}

	/**
	 * Разбивает SQL на отдельные операторы с учётом строк и комментариев.
	 */
	private function splitSql($sql) {
		$statements = array();
		$buffer = '';
		$length = strlen($sql);
		$inSingle = false;
		$inDouble = false;
		$inLineComment = false;
		$inBlockComment = false;
		for ($i = 0; $i < $length; $i++) {
			$ch = $sql[$i];
			$next = ($i + 1 < $length) ? $sql[$i + 1] : '';
			if ($inLineComment) {
				if ($ch === "\n") {
					$inLineComment = false;
					$buffer .= "\n";
				}
				continue;
			}
			if ($inBlockComment) {
				if ($ch === '*' && $next === '/') {
					$inBlockComment = false;
					$i++;
				}
				continue;
			}
			if (!$inSingle && !$inDouble && $ch === '-' && $next === '-') {
				$inLineComment = true;
				$i++;
				continue;
			}
			if (!$inSingle && !$inDouble && $ch === '/' && $next === '*') {
				$inBlockComment = true;
				$i++;
				continue;
			}
			if ($ch === "'" && !$inDouble) {
				$buffer .= $ch;
				if ($inSingle && $next === "'") {
					$buffer .= $next;
					$i++;
					continue;
				}
				$inSingle = !$inSingle;
				continue;
			}
			if ($ch === '"' && !$inSingle) {
				$inDouble = !$inDouble;
				$buffer .= $ch;
				continue;
			}
			if ($ch === ';' && !$inSingle && !$inDouble) {
				$statements[] = $buffer;
				$buffer = '';
				continue;
			}
			$buffer .= $ch;
		}
		if (trim($buffer) !== '') {
			$statements[] = $buffer;
		}
		return $statements;
	}

	// ------------------------------------------------------------------
	// Файловые операции и блокировка
	// ------------------------------------------------------------------

	private function writeFileReplacing($source, $target) {
		$dir = dirname($target);
		if (!is_dir($dir)) {
			$this->ensureDir($dir);
		}
		$tmp = $target . '.tmp-' . getmypid() . '-' . mt_rand(1000, 9999);
		if (!@copy($source, $tmp)) {
			throw new RuntimeException('Не удалось записать временный файл: ' . $target);
		}
		if (!@rename($tmp, $target)) {
			@unlink($target);
			if (!@rename($tmp, $target)) {
				if (!@copy($tmp, $target)) {
					@unlink($tmp);
					throw new RuntimeException('Не удалось заменить файл: ' . $target);
				}
				@unlink($tmp);
			}
		}
	}

	private function backupFile($source, $dest, $stripMcpPassword = false) {
		$dir = dirname($dest);
		if (!is_dir($dir)) {
			$this->ensureDir($dir);
		}
		if ($stripMcpPassword) {
			$raw = @file_get_contents($source);
			if ($raw === false) {
				throw new RuntimeException('Не удалось прочитать файл для резервной копии: ' . $source);
			}
			if (@file_put_contents($dest, $this->sanitizeLegacyMcpPassword($raw), LOCK_EX) === false) {
				throw new RuntimeException('Не удалось создать резервную копию файла: ' . $source);
			}
			return;
		}
		if (!@copy($source, $dest)) {
			throw new RuntimeException('Не удалось создать резервную копию файла: ' . $source);
		}
	}

	private function hasLegacyMcpPasswordConstant($source) {
		return preg_match("/(define\\s*\\(\\s*'MCP_PASSWORD'\\s*,\\s*')((?:[^'\\\\]|\\\\.)*)('\\s*\\)\\s*;)/", $source) === 1;
	}

	private function extractLegacyMcpPassword($source) {
		if (!preg_match("/(define\\s*\\(\\s*'MCP_PASSWORD'\\s*,\\s*')((?:[^'\\\\]|\\\\.)*)('\\s*\\)\\s*;)/", $source, $matches)) {
			return '';
		}
		return str_replace(array('\\\\', "\\'"), array('\\', "'"), $matches[2]);
	}

	private function sanitizeLegacyMcpPassword($source) {
		$updated = preg_replace_callback("/(define\\s*\\(\\s*'MCP_PASSWORD'\\s*,\\s*')((?:[^'\\\\]|\\\\.)*)('\\s*\\)\\s*;)/", function ($matches) {
			return $matches[1] . $matches[3];
		}, $source, 1, $count);
		if ($updated === null || $count !== 1) {
			return $source;
		}
		return $updated;
	}

	private function writeMcpPassFile($path, $password) {
		$content = "<?php\n"
			. "// Создано обновлением User CMS. Файл не обновляется автоматически.\n"
			. "if (!defined('MCP_PASS_GUARD')) {\n"
			. "    exit;\n"
			. "}\n"
			. "define('MCP_PASSWORD_HASH', '" . md5($password) . "');\n";
		if (@file_put_contents($path, $content, LOCK_EX) === false) {
			throw new RuntimeException('Не удалось записать пароль MCP в mcp_pass.php.');
		}
	}

	private function restoreLegacyMcpPassword($path, $password) {
		$source = @file_get_contents($path);
		if ($source === false || $password === '') {
			return;
		}
		$escaped = str_replace(array('\\', "'"), array('\\\\', "\\'"), $password);
		$updated = preg_replace_callback("/(define\\s*\\(\\s*'MCP_PASSWORD'\\s*,\\s*')((?:[^'\\\\]|\\\\.)*)('\\s*\\)\\s*;)/", function ($matches) use ($escaped) {
			return $matches[1] . $escaped . $matches[3];
		}, $source, 1, $count);
		if ($updated !== null && $count === 1) {
			@file_put_contents($path, $updated);
		}
	}

	private function removeDir($dir) {
		if (!is_dir($dir)) {
			return;
		}
		$items = @scandir($dir);
		if (!is_array($items)) {
			@rmdir($dir);
			return;
		}
		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}
			$path = $dir . '/' . $item;
			if (is_dir($path) && !is_link($path)) {
				$this->removeDir($path);
			} else {
				@unlink($path);
			}
		}
		@rmdir($dir);
	}

	private function cleanupOldBackups() {
		$dir = $this->getBackupsDir();
		if (!is_dir($dir)) {
			return;
		}
		$items = @scandir($dir);
		if (!is_array($items)) {
			return;
		}
		$dirs = array();
		foreach ($items as $item) {
			if ($item === '.' || $item === '..') {
				continue;
			}
			if (is_dir($dir . '/' . $item)) {
				$dirs[] = $item;
			}
		}
		rsort($dirs, SORT_STRING);
		foreach (array_slice($dirs, self::BACKUPS_TO_KEEP) as $old) {
			$this->removeDir($dir . '/' . $old);
		}
	}

	private function acquireLock() {
		$path = $this->getUpdatesDir() . '/' . self::LOCK_FILE;
		$fp = @fopen($path, 'c');
		if (!$fp) {
			return false;
		}
		if (!@flock($fp, LOCK_EX | LOCK_NB)) {
			fclose($fp);
			return false;
		}
		ftruncate($fp, 0);
		fwrite($fp, date('c') . ' ' . getmypid() . "\n");
		fflush($fp);
		$this->lockHandle = $fp;
		return true;
	}

	private function releaseLock() {
		if ($this->lockHandle !== null) {
			@flock($this->lockHandle, LOCK_UN);
			@fclose($this->lockHandle);
			$this->lockHandle = null;
		}
	}
}
