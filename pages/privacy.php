<?php

declare(strict_types=1);

$pageTitle = t('privacy_title');
$pageDesc = t('privacy_description');
require __DIR__ . '/../templates/header.php';
?>
<section class="mx-auto max-w-3xl px-4 py-20 sm:px-6">
  <h1 class="text-balance font-display text-4xl font-bold tracking-tight" :class="dark ? 'text-white' : 'text-void-900'"><?= htmlspecialchars(t('privacy_title')) ?></h1>
  <p class="mt-6 text-base leading-7" :class="dark ? 'text-void-300' : 'text-void-600'"><?= htmlspecialchars(t('privacy_intro')) ?></p>
  <?php foreach (['browser', 'analytics', 'requests'] as $part): ?>
  <h2 class="mt-10 font-display text-lg font-semibold" :class="dark ? 'text-white' : 'text-void-900'"><?= htmlspecialchars(t("privacy_{$part}_title")) ?></h2>
  <p class="mt-3 text-base leading-7" :class="dark ? 'text-void-300' : 'text-void-600'"><?= htmlspecialchars(t("privacy_{$part}_text")) ?></p>
  <?php endforeach; ?>
  <h2 class="mt-10 font-display text-lg font-semibold" :class="dark ? 'text-white' : 'text-void-900'"><?= htmlspecialchars(t('privacy_operator_title')) ?></h2>
  <p class="mt-3 text-base leading-7" :class="dark ? 'text-void-300' : 'text-void-600'"><?= htmlspecialchars(t('operator_line')) ?></p>
  <p class="mt-3 text-base leading-7" :class="dark ? 'text-void-300' : 'text-void-600'"><?= htmlspecialchars(t('privacy_contact_text')) ?> <a href="mailto:mail@arcanada.ai" class="underline transition-colors hover:text-violet-400">mail@arcanada.ai</a></p>
</section>
<?php require __DIR__ . '/../templates/footer.php'; ?>
