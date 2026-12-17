<?php
/**
 * Административная модель блога: обёртка над общим хранилищем.
 */
class model_component_core_blog extends model
{
    /** @var model_blog_store */
    public $store;

    public function __construct($dbh)
    {
        parent::__construct($dbh);
        require_once dirname(__DIR__) . '/model_blog_store.php';
        $this->store = new model_blog_store($dbh);
        $this->store->ensure_installed();
    }
}
