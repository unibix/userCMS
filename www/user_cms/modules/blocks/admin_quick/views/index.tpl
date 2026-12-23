<?php
/**
 * @var bool   $logged_in
 * @var string $admin_url
 * @var string $edit_url
 * @var string $storage_key
 */
?>
<nav class="uqa-panel" data-uqa-panel data-uqa-storage="<?php echo htmlspecialchars($storage_key, ENT_QUOTES, 'UTF-8'); ?>" aria-label="Быстрый доступ к админке">
    <?php if ($edit_url !== ''): ?>
    <a class="btn btn-secondary uqa-action" href="<?php echo htmlspecialchars($edit_url, ENT_QUOTES, 'UTF-8'); ?>" title="Редактировать текущую страницу">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <path d="M12 20h9"></path>
            <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4Z"></path>
        </svg>
        <span>Редактировать</span>
    </a>
    <?php endif; ?>
    <a class="btn btn-primary uqa-action" href="<?php echo htmlspecialchars($admin_url, ENT_QUOTES, 'UTF-8'); ?>" title="Перейти в админку">
        <svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
            <rect x="3" y="3" width="7" height="7" rx="1"></rect>
            <rect x="14" y="3" width="7" height="7" rx="1"></rect>
            <rect x="14" y="14" width="7" height="7" rx="1"></rect>
            <rect x="3" y="14" width="7" height="7" rx="1"></rect>
        </svg>
        <span>Админка</span>
    </a>
    <button type="button" class="uqa-handle" data-uqa-handle aria-label="Переместить панель" title="Перетащите, чтобы переместить панель. Двойной клик — вернуть вниз по центру.">
        <svg viewBox="0 0 24 24" width="18" height="18" fill="currentColor" aria-hidden="true" focusable="false">
            <circle cx="9" cy="5" r="1.5"></circle>
            <circle cx="15" cy="5" r="1.5"></circle>
            <circle cx="9" cy="12" r="1.5"></circle>
            <circle cx="15" cy="12" r="1.5"></circle>
            <circle cx="9" cy="19" r="1.5"></circle>
            <circle cx="15" cy="19" r="1.5"></circle>
        </svg>
    </button>
</nav>
