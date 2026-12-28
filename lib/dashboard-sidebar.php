<?php if (realpath(__FILE__) === realpath($_SERVER['SCRIPT_FILENAME'] ?? '')) { http_response_code(404); exit; } ?>
  <aside class="sidebar" id="sidebar">
    <a href="/dashboard" class="sidebar-brand" aria-label="Beranda admin"><?= brand() ?></a>

    <?php if ($showCreateAccess): ?>
    <button type="button" class="btn btn-primary btn-block create-button" data-open="form-modal">
      <?= icon('plus', 18) ?> Tambah akses
    </button>
    <?php else: ?>
    <a class="btn btn-primary btn-block create-button" href="/dashboard?open=create-access">
      <?= icon('plus', 18) ?> Tambah akses
    </a>
    <?php endif; ?>

    <nav class="main-nav" aria-label="Navigasi admin">
      <a href="/dashboard#pesanan"><?= icon('file') ?> Pesanan masuk<?php if ($orderCounts['active'] > 0): ?> <span class="nav-count"><?= $orderCounts['active'] ?></span><?php endif; ?></a>
      <a href="/dashboard#akses" <?= $activeSection === 'access' ? 'class="active" aria-current="page"' : '' ?>><?= icon('shield') ?> Akses PRO</a>
      <a href="/dashboard?section=discounts" <?= $activeSection === 'discounts' ? 'class="active" aria-current="page"' : '' ?>><?= icon('shield') ?> Diskon PRO</a>
      <a href="/dashboard?section=ai" <?= $activeSection === 'ai' ? 'class="active" aria-current="page"' : '' ?>><?= icon('chart') ?> AI &amp; Kredit</a>
      <a href="/dashboard?section=notices" <?= $activeSection === 'notices' ? 'class="active" aria-current="page"' : '' ?>><?= icon('file') ?> Iklan &amp; Announcement</a>
    </nav>

    <div class="sidebar-spacer"></div>

    <a href="https://ulanganku.vercel.app" class="sidebar-link" target="_blank" rel="noopener noreferrer">
      <?= icon('external', 17) ?> Halaman utama
    </a>

    <div class="account-card">
      <span class="avatar-fallback"><?= e(strtoupper(substr($admin, 0, 1))) ?></span>
      <div class="account-text">
        <strong title="<?= e($admin) ?>"><?= e($admin) ?></strong>
        <span>Administrator</span>
      </div>
      <form method="post" action="/logout">
        <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
        <button class="icon-button" type="submit" aria-label="Keluar" title="Keluar"><?= icon('logout', 17) ?></button>
      </form>
    </div>
  </aside>

  <button type="button" class="sidebar-backdrop" id="sidebar-backdrop" aria-label="Tutup menu" hidden data-toggle-sidebar></button>
