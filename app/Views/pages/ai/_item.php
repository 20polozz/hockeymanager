<?php
/** @var array $item */
$status = (string)$item['status'];
$labels = ['proposta' => 'Pendent de revisar', 'aplicada' => 'Aplicat', 'desfeta' => 'Desfet', 'error' => 'No es pot aplicar', 'resposta' => 'Resposta'];
$changes = (array)json_decode((string)($item['changes'] ?? '[]'), true);
$actions = ['edit' => 'Modifica', 'create' => 'Crea', 'delete' => 'Elimina'];
$id = (int)$item['id'];
?>
<article class="panel ai-item is-<?= e($status) ?>" id="ia-<?= $id ?>">
  <header class="ai-item-head">
    <p class="ai-prompt"><?= nl2br(e((string)$item['prompt'])) ?></p>
    <span class="ai-badge is-<?= e($status) ?>"><?= e($labels[$status] ?? $status) ?></span>
  </header>
  <p class="ai-when muted small"><?= e(ago((string)$item['created_at'])) ?><?php if ((int)($item['tokens'] ?? 0) > 0): ?> · <?= e(number_format((int)$item['tokens'], 0, ',', '.')) ?> tokens<?php endif; ?></p>
  <?php if (!empty($item['summary'])): ?>
    <div class="ai-summary"><span class="ai-summary-icon"><?= icon('sparkles', 'icon icon-sm') ?></span><p><?= nl2br(e((string)$item['summary'])) ?></p></div>
  <?php endif; ?>
  <?php if ($status === 'error' && !empty($item['errors'])): ?>
    <div class="alert alert-error small"><?= nl2br(e((string)$item['errors'])) ?></div>
  <?php endif; ?>

  <?php if ($changes): ?>
    <details class="ai-files"<?= $status === 'proposta' ? ' open' : '' ?>>
      <summary><?= count($changes) ?> fitxer<?= count($changes) === 1 ? '' : 's' ?> afectat<?= count($changes) === 1 ? '' : 's' ?> <span class="muted small">(per a qui en sap de codi)</span></summary>
      <?php foreach ($changes as $c): ?>
        <div class="ai-file">
          <div class="ai-file-name"><span class="ai-act is-<?= e((string)($c['action'] ?? '')) ?>"><?= e($actions[$c['action'] ?? ''] ?? (string)($c['action'] ?? '')) ?></span> <code><?= e((string)($c['path'] ?? '')) ?></code></div>
          <?php if (($c['action'] ?? '') === 'create'): ?>
            <pre class="ai-diff"><code class="ai-add"><?= e(mb_substr((string)($c['content'] ?? ''), 0, 6000)) ?></code></pre>
          <?php elseif (($c['action'] ?? '') === 'edit'): ?>
            <?php foreach ((array)($c['edits'] ?? []) as $ed): ?>
              <pre class="ai-diff"><code class="ai-del"><?= e((string)($ed['search'] ?? '')) ?></code><code class="ai-add"><?= e((string)($ed['replace'] ?? '')) ?></code></pre>
            <?php endforeach; ?>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </details>
  <?php endif; ?>

  <div class="ai-actions">
    <?php if ($status === 'proposta'): ?>
      <form method="post" action="<?= e(url('/ia/' . $id . '/aplica')) ?>"><?= csrf_field() ?>
        <button class="btn btn-primary" type="submit"><?= icon('check', 'icon icon-sm') ?> Aplica</button></form>
    <?php endif; ?>
    <?php if ($status === 'aplicada'): ?>
      <form method="post" action="<?= e(url('/ia/' . $id . '/desfes')) ?>"><?= csrf_field() ?>
        <button class="btn" type="submit"><?= icon('undo', 'icon icon-sm') ?> Desfés</button></form>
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
</article>
