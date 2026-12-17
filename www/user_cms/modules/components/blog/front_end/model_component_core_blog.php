<?php
/**
 * Публичная модель блога. Использует общее хранилище, чтобы CRUD,
 * импорт и MCP работали с теми же правилами и ограничениями.
 */
require_once __DIR__ . '/../model_blog_store.php';

class model_component_core_blog extends model_blog_store
{
}
