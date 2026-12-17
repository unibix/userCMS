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
        // Rewrite this code for your system
        // if (empty($_SESSION['filebrowser'])) {
        //     trigger_error('You do not have permission to view this directory, E_USER_WARNING);
        // }

	    // read more https://github.com/xdan/jodit-connectors#configuration
        // throw new \ErrorException('You need override `checkAuthentication` method in file `Application.php` more https://github.com/xdan/jodit-connectors#configuration', 501);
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

