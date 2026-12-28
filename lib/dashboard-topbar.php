<?php if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(404); exit; } ?>
  <main class="workspace">
    <header class="topbar">
      <button type="button" class="icon-button mobile-menu" aria-label="Buka menu" data-toggle-sidebar><?= icon('menu') ?></button>
      <div class="topbar-title"><?= e($pageTitle) ?></div>
      <?php if ($showCreateAccess): ?>
      <div class="topbar-actions">
        <button type="button" class="btn btn-primary" data-open="form-modal"><?= icon('plus', 16) ?> Tambah akses</button>
      </div>
      <?php else: ?>
      <div class="topbar-actions">
        <a class="btn btn-primary" href="/dashboard?open=create-access"><?= icon('plus', 16) ?> Tambah akses</a>
      </div>
      <?php endif; ?>
    </header>
