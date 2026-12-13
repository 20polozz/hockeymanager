<?php
/** @var bool $configured @var bool $fromConfig @var string $keyHint @var string $model @var array $items @var array|null $balance @var int $limit @var int $total @var int $appliedAll @var int $spent */
use App\Services\DeepSeek;

$applied = $appliedAll;
?>
<div class="ai-page">
  <div class="ai-main">
    <section class="ai-hero">
      <div class="ai-hero-head">
        <span class="ai-hero-icon"><?= icon('sparkles', 'icon') ?></span>
        <div>
          <h2>Què vols canviar de l'app?</h2>
          <p>Explica-ho amb les teves paraules. L'assistent et prepara els canvis i tu decideixes si s'apliquen.</p>
        </div>
      </div>

      <?php if ($configured): ?>
        <form class="ai-compose" method="post" action="<?= e(url('/ia/peticio')) ?>" data-ai-ask>
          <?= csrf_field() ?>
          <textarea name="prompt" rows="3" maxlength="6000" required aria-label="Què vols que faci l'assistent?"
                    placeholder="Ex.: Afegeix a la fitxa de cada jugadora un camp per al número de samarreta i mostra'l a la llista."></textarea>
          <div class="ai-compose-foot">
            <span class="ai-compose-hint"><?= icon('clock', 'icon icon-sm') ?> Pot trigar un minut</span>
            <button class="btn ai-send" type="submit"><?= icon('send', 'icon icon-sm') ?> Envia</button>
          </div>
        </form>
      <?php else: ?>
        <div class="ai-hero-setup">
          <p><strong>Primer connecta DeepSeek.</strong> Necessites una clau d'API (el pas a pas és aquí al costat).</p>
        </div>
      <?php endif; ?>
      <div class="ai-progress" data-ai-progress hidden role="status" aria-live="polite"></div>
    </section>

    <section class="ai-history" id="historial">
      <div class="ai-history-head">
        <h3>Historial</h3>
        <?php if ($items): ?><span class="muted small"><?= $total ?> petici<?= $total === 1 ? 'ó' : 'ons' ?> · <?= $applied ?> aplicad<?= $applied === 1 ? 'a' : 'es' ?></span><?php endif; ?>
      </div>
      <div class="ai-list" data-ai-list>
        <?php foreach ($items as $item): ?>
          <?= App\Core\View::partial('pages/ai/_item', ['item' => $item]) ?>
        <?php endforeach; ?>
      </div>
      <?php if ($total > count($items)): ?>
        <a class="btn ai-more" href="<?= e(url('/ia', ['n' => $limit + 10])) ?>#historial"><?= icon('chevron-down', 'icon icon-sm') ?> Mostra'n més <span class="muted small">(<?= $total - count($items) ?> més antigues)</span></a>
      <?php endif; ?>
      <?php if (!$items): ?>
        <div class="ai-empty" data-ai-empty>
          <?= icon('sparkles', 'icon') ?>
          <p>Encara no has demanat res.<br><span class="muted">Les teves peticions i els canvis apareixeran aquí.</span></p>
        </div>
      <?php endif; ?>
    </section>
  </div>

  <aside class="ai-side">
    <section class="panel ai-how">
      <h3>Com funciona</h3>
      <ol class="ai-how-steps">
        <li><span>1</span><div><strong>Demana-ho</strong><p>Escriu què vols afegir, canviar o treure.</p></div></li>
        <li><span>2</span><div><strong>Revisa la proposta</strong><p>T'explica què canviarà. Si no és això, corregeix-lo.</p></div></li>
        <li><span>3</span><div><strong>Aplica o desfés</strong><p>No es toca res fins que prems Aplica, i tot es pot desfer.</p></div></li>
      </ol>
    </section>

    <section class="panel ai-config">
      <div class="ai-config-head">
        <h3>DeepSeek</h3>
        <?php if ($configured): ?>
          <span class="ai-pill is-ok"><span class="dot"></span> Connectat</span>
        <?php else: ?>
          <span class="ai-pill"><span class="dot"></span> Sense connectar</span>
        <?php endif; ?>
      </div>
      <?php if ($configured): ?>
        <?php if ($balance): ?>
          <div class="ai-balance<?= !$balance['available'] ? ' is-empty' : '' ?>">
            <span class="ai-balance-label">Saldo disponible</span>
            <strong><?= e($balance['amount']) ?> <small><?= e($balance['currency'] === 'USD' ? '$' : ($balance['currency'] === 'CNY' ? '¥' : $balance['currency'])) ?></small></strong>
            <?php if (!$balance['available']): ?><span class="small">Sense saldo: afegeix-ne a <a href="https://platform.deepseek.com/top_up" target="_blank" rel="noopener">DeepSeek</a></span><?php endif; ?>
          </div>
        <?php endif; ?>
        <dl class="ai-config-info">
          <div><dt>Clau</dt><dd><code><?= e($keyHint) ?></code><?= $fromConfig ? ' <span class="muted small">(config.php)</span>' : '' ?></dd></div>
          <?php if ($spent > 0): ?>
            <div><dt>Gastat (historial)</dt><dd><?= e(number_format($spent, 0, ',', '.')) ?> tokens</dd></div>
          <?php endif; ?>
          <div><dt>Model</dt><dd><?= e(trim(explode('(', DeepSeek::MODELS[$model])[0])) ?></dd></div>
        </dl>
        <details class="ai-config-edit">
          <summary>Canvia la clau o el model</summary>
          <?= App\Core\View::partial('pages/ai/_key', ['model' => $model, 'canDelete' => !$fromConfig]) ?>
        </details>
      <?php else: ?>
        <ol class="ai-steps">
          <li>Entra a <a href="https://platform.deepseek.com" target="_blank" rel="noopener">platform.deepseek.com</a> i crea un compte.</li>
          <li>A <strong>Top up</strong>, afegeix-hi saldo (amb 2–5 € en tens per a molts canvis).</li>
          <li>A <strong>API keys</strong>, crea una clau i copia-la (comença per <code>sk-</code>).</li>
          <li>Enganxa-la aquí i desa.</li>
        </ol>
        <?= App\Core\View::partial('pages/ai/_key', ['model' => $model]) ?>
      <?php endif; ?>
    </section>

    <p class="ai-rescue"><?= icon('shield-check', 'icon icon-sm') ?><span>Si mai un canvi trenca la web i no pots entrar, obre <code>/rescat.php</code> per desfer l'últim canvi.</span></p>
  </aside>
</div>
