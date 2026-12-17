<?php
use Jodit\Application;

class JoditRestApplication extends Application {
    /**
     * @example Jodit connector in Joomla
     * ```php
     * function checkPermissions() {
     *      $user = JFactory::getUser();
     *      if (!$user->id) {
     *           trigger_error('You are not authorized!', E_USER_WARNING);
     *      }
     * }
     * ```
     */
    function checkAuthentication() {
        // Файловый менеджер доступен только администраторам, авторизованным в админке CMS.
        // Сессия читается тем же session_start(), что и в www/user_cms/user_cms_core.php.
        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }

        $login  = isset($_SESSION['login']) ? (string) $_SESSION['login'] : '';
        $auth   = isset($_SESSION['auth']) ? (int) $_SESSION['auth'] : 0;
        $access = isset($_SESSION['access']) ? (int) $_SESSION['access'] : 0;

        // Как и в user_cms_core.php: access может отсутствовать в старых сессиях.
        if ($auth < 1 || $login === '' || (isset($_SESSION['access']) && $access < 1)) {
            $this->denyAccess();
        }

        // Дополнительно проверяем, что пользователь существует, активен и имеет доступ в админку.
        // Каталог connector: www/user_cms/modules/addons/jodit/connector → сайт: www.
        $siteRoot = dirname(__DIR__, 5);
        $dbPath   = $siteRoot . DIRECTORY_SEPARATOR . 'db.sqlite';

        try {
            if (!is_file($dbPath)) {
                $this->denyAccess();
            }
            $pdo = new \PDO('sqlite:' . $dbPath);
            $pdo->setAttribute(\PDO::ATTR_ERRMODE, \PDO::ERRMODE_EXCEPTION);
            $stmt = $pdo->prepare(
                'SELECT id FROM users WHERE login = ? AND active > 0 AND access_level >= 1 LIMIT 1'
            );
            $stmt->execute(array($login));
            if ($stmt->fetchColumn() === false) {
                $this->denyAccess();
            }
        } catch (\Throwable $e) {
            // Ошибка БД не должна открывать доступ: отвечаем отказом.
            $this->denyAccess();
        }
    }

    /**
     * Отказ в доступе: JSON в формате коннектора, чтобы Jodit показал сообщение, а не битый файл.
     */
    private function denyAccess() {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
        }
        echo json_encode(array(
            'success' => false,
            'time'    => date('Y-m-d H:i:s'),
            'data'    => array(
                'messages' => array('Доступ к файловому менеджеру только для авторизованных администраторов.'),
                'code'     => 403,
            ),
        ), JSON_UNESCAPED_UNICODE);
        exit;
    }

    /**
     * Jodit 4 expects data.sources as a list of sources with names.
     * The bundled connector 2.x returns an object keyed by source name.
     */
    private function normalizeSources(array $sources) {
        $result = [];
        foreach ($sources as $name => $source) {
            $item = (array) $source;
            if (!isset($item['name'])) {
                $item['name'] = (string) $name;
            }
            $result[] = $item;
        }
        return $result;
    }

    public function actionFiles() {
        $result = parent::actionFiles();
        if (isset($result['sources']) && is_array($result['sources'])) {
            $result['sources'] = $this->normalizeSources($result['sources']);
        }
        return $result;
    }

    public function actionFolders() {
        $result = parent::actionFolders();
        if (isset($result['sources']) && is_array($result['sources'])) {
            $result['sources'] = $this->normalizeSources($result['sources']);
        }
        return $result;
    }

    public function actionFileMove() {
        return $this->actionMove();
    }

    public function actionFolderMove() {
        return $this->actionMove();
    }

    public function actionFileRename() {
        return $this->renameItem(false);
    }

    public function actionFolderRename() {
        return $this->renameItem(true);
    }

    private function renameItem($isFolder) {
        $source = $this->getSource();
        $path = $source->getPath();
        $this->accessControl->checkPermission($this->getUserRole(), $this->action, $path);

        $name = basename(str_replace('\\', '/', (string) $this->request->name));
        $newName = trim((string) $this->request->newname);

        if ($name === '' || $name === '.' || $name === '..' || $newName === '' ||
            $newName === '.' || $newName === '..' || strpbrk($newName, '/\\') !== false) {
            throw new \Exception('The name for renaming has not been set', \Jodit\Consts::ERROR_CODE_NOT_ACCEPTABLE);
        }

        $root = realpath($source->getRoot());
        $sourcePath = realpath($path . $name);

        if (!$sourcePath || strpos($sourcePath, $root . DIRECTORY_SEPARATOR) !== 0) {
            throw new \Exception('File or directory not exists', \Jodit\Consts::ERROR_CODE_NOT_EXISTS);
        }

        if ($isFolder && !is_dir($sourcePath)) {
            throw new \Exception('It is not a directory!', \Jodit\Consts::ERROR_CODE_IS_NOT_WRITEBLE);
        }

        if (!$isFolder && !is_file($sourcePath)) {
            throw new \Exception('It is not a file!', \Jodit\Consts::ERROR_CODE_IS_NOT_WRITEBLE);
        }

        if (realpath($path . $newName) !== false) {
            throw new \Exception('File or directory already exists', \Jodit\Consts::ERROR_CODE_NOT_ACCEPTABLE);
        }

        if (!rename($sourcePath, $path . $newName)) {
            throw new \Exception('Rename failed!', \Jodit\Consts::ERROR_CODE_IS_NOT_WRITEBLE);
        }

        return ['messages' => ['Renamed']];
    }

}

use Jodit\Jodit;

class JoditUserChanges extends Jodit{
    /** fixes imageantialias function bug in simpleimage */
    function imageantialias($a, $b){
        return true;
    }
}

