<?php
/** @var bool $configured @var bool $fromConfig @var string $keyHint @var string $model @var array $items */
use App\Services\DeepSeek;
?>
<div class="ai-page">
  <p class="ai-intro muted">Explica amb les teves paraules què vols afegir, canviar o treure de la pàgina. L'assistent (DeepSeek) et proposarà els canvis, els revises i només s'apliquen si prems <strong>Aplica</strong>. Qualsevol canvi es pot desfer.</p>

  <?php if (!$configured): ?>
    <section class="panel ai-setup">
      <?= component('panel_head', ['title' => 'Connecta DeepSeek']) ?>
      <ol class="ai-steps">
        <li>Entra a <a href="https://platform.deepseek.com" target="_blank" rel="noopener">platform.deepseek.com</a> i crea un compte.</li>
        <li>A <strong>Top up</strong>, afegeix-hi saldo (amb 2–5 € en tens per a molts canvis).</li>
        <li>A <strong>API keys</strong>, crea una clau nova i copia-la (comença per <code>sk-</code>).</li>
        <li>Enganxa-la aquí sota i desa.</li>
      </ol>
      <?= App\Core\View::partial('pages/ai/_key', ['model' => $model]) ?>
    </section>
  <?php else: ?>
    <section class="panel ai-ask">
      <form class="form" method="post" action="<?= e(url('/ia/peticio')) ?>" data-ai-ask>
        <?= csrf_field() ?>
        <label class="field"><span>Què vols que faci?</span>
          <textarea name="prompt" rows="4" maxlength="6000" required placeholder="Ex.: Afegeix a la fitxa de cada jugadora un camp per al número de samarreta i mostra'l a la llista de jugadores."></textarea></label>
        <div class="ai-ask-foot">
          <button class="btn btn-primary" type="submit"><?= icon('send', 'icon icon-sm') ?> Envia</button>
          <span class="muted small">Pot trigar un minut.</span>
        </div>
      </form>
      <div class="ai-progress" data-ai-progress hidden role="status" aria-live="polite"></div>
    </section>
  <?php endif; ?>

  <div class="ai-list" data-ai-list>
    <?php foreach ($items as $item): ?>
      <?= App\Core\View::partial('pages/ai/_item', ['item' => $item]) ?>
    <?php endforeach; ?>
  </div>

  <?php if ($configured): ?>
    <details class="panel ai-settings">
      <summary><?= icon('settings', 'icon icon-sm') ?> Configuració de DeepSeek <span class="muted small">· clau <?= e($keyHint) ?> · <?= e(DeepSeek::MODELS[$model]) ?></span></summary>
      <?php if ($fromConfig): ?>
        <p class="muted small">La clau està posada a <code>config.php</code>.</p>
      <?php endif; ?>
      <?= App\Core\View::partial('pages/ai/_key', ['model' => $model, 'canDelete' => !$fromConfig]) ?>
      <p class="muted small">Si mai un canvi trenca la pàgina i no pots entrar, obre <code>/rescat.php</code>: desfà l'últim canvi de l'assistent amb la clau d'instal·lació de <code>config.php</code>.</p>
    </details>
  <?php endif; ?>
</div>
