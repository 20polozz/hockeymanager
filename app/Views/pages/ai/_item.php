<?php
/** @var array $item */
$status = (string)$item['status'];
$labels = ['proposta' => 'Pendent de revisar', 'aplicada' => 'Aplicat', 'desfeta' => 'Desfet', 'error' => 'No es pot aplicar', 'resposta' => 'Resposta'];
$stored = App\Controllers\AiController::stored($item);
$files = $stored['files'];
$data = $stored['data'];
$id = (int)$item['id'];
?>
<article class="panel ai-item is-<?= e($status) ?>" id="ia-<?= $id ?>">
 <details class="ai-item-fold"<?= $status === 'proposta' ? ' open' : '' ?>>
  <summary class="ai-item-head">
    <span class="ai-item-title">
      <span class="ai-prompt"><?= e((string)$item['prompt']) ?></span>
      <span class="ai-when muted small"><?= e(ago((string)$item['created_at'])) ?></span>
    </span>
    <span class="ai-badge is-<?= e($status) ?>"><?= e($labels[$status] ?? $status) ?></span>
    <?= icon('chevron-down', 'icon icon-sm ai-chevron') ?>
  </summary>
  <div class="ai-item-body">
  <?php if (!empty($item['summary'])): ?>
    <div class="ai-summary"><span class="ai-summary-icon"><?= icon('sparkles', 'icon icon-sm') ?></span><p><?= nl2br(e((string)$item['summary'])) ?></p></div>
  <?php endif; ?>
  <?php if ($status === 'error'): ?>
    <div class="ai-error">
      <p><strong>L'assistent no ho ha pogut preparar bé</strong> i no s'ha canviat res. Torna-ho a enviar o explica-ho d'una altra manera aquí sota.</p>
      <?php if (!empty($item['errors'])): ?>
        <details><summary>Detalls tècnics</summary><p class="small"><?= nl2br(e((string)$item['errors'])) ?></p></details>
      <?php endif; ?>
    </div>
  <?php endif; ?>

  <?php if (($data || $files) && $status !== 'error'): ?>
    <ul class="ai-effects">
      <?php foreach ($data as $op): ?>
        <li><?= icon('check', 'icon icon-sm') ?><span><?= e((string)($op['description'] ?: 'Canvi de dades')) ?><?php if (isset($op['rows']) && $status !== 'error'): ?> <em><?= (int)$op['rows'] === 1 ? '1 registre' : e(number_format((int)$op['rows'], 0, ',', '.')) . ' registres' ?></em><?php endif; ?></span></li>
      <?php endforeach; ?>
      <?php if ($files): ?>
        <li><?= icon('settings', 'icon icon-sm') ?><span>Canvia com es veu o funciona l'app<?= count($files) > 1 ? ' (' . count($files) . ' parts)' : '' ?></span></li>
      <?php endif; ?>
    </ul>
  <?php endif; ?>

  <div class="ai-actions">
    <?php if ($status === 'proposta'): ?>
      <form method="post" action="<?= e(url('/ia/' . $id . '/aplica')) ?>"><?= csrf_field() ?>
        <button class="btn btn-primary" type="submit"><?= icon('check', 'icon icon-sm') ?> Aplica</button></form>
    <?php endif; ?>
    <?php if ($status === 'aplicada'): ?>
      <form method="post" action="<?= e(url('/ia/' . $id . '/desfes')) ?>"><?= csrf_field() ?>
        <button class="btn ai-undo" type="submit"><?= icon('undo', 'icon icon-sm') ?> Desfés</button></form>
    <?php endif; ?>
    <?php if ($status === 'error'): ?>
      <form method="post" action="<?= e(url('/ia/peticio')) ?>" data-ai-ask><?= csrf_field() ?>
        <input type="hidden" name="prompt" value="<?= e((string)$item['prompt']) ?>">
        <button class="btn btn-primary" type="submit"><?= icon('send', 'icon icon-sm') ?> Torna-ho a provar</button></form>
    <?php endif; ?>
    <?php if (in_array($status, ['proposta', 'error', 'resposta'], true)): ?>
      <form method="post" action="<?= e(url('/ia/' . $id . '/descarta')) ?>"><?= csrf_field() ?>
        <button class="btn" type="submit"><?= icon('x', 'icon icon-sm') ?> Descarta</button></form>
    <?php endif; ?>
  </div>

  <?php if (in_array($status, ['proposta', 'error', 'resposta'], true)): ?>
    <form class="ai-refine" method="post" action="<?= e(url('/ia/peticio')) ?>" data-ai-ask>
      <?= csrf_field() ?>
      <input type="hidden" name="parent" value="<?= $id ?>">
      <input type="text" name="prompt" maxlength="2000" required placeholder="No és ben bé això? Explica què cal canviar…" aria-label="Correcció per a l'assistent">
      <button class="btn" type="submit"><?= icon('send', 'icon icon-sm') ?></button>
    </form>
  <?php endif; ?>
    <?php if ((int)($item['tokens'] ?? 0) > 0): ?><p class="ai-tokens muted small"><?= e(number_format((int)$item['tokens'], 0, ',', '.')) ?> tokens</p><?php endif; ?>
  </div>
 </details>
</article>
