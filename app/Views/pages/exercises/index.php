<?php
/** @var string $q @var string $cat @var bool $fav @var array $exercises @var bool $canManage */
use App\Repositories\ExerciseRepository as Ex;
$base = array_filter(['q' => $q, 'preferits' => $fav ? '1' : '']);
$self = url('/exercicis', array_filter(['q' => $q, 'categoria' => $cat, 'preferits' => $fav ? '1' : '']));
?>
<div class="page-head">
  <form class="inline-search" method="get" action="<?= e(url('/exercicis')) ?>">
    <?php if ($cat): ?><input type="hidden" name="categoria" value="<?= e($cat) ?>"><?php endif; ?>
    <?php if ($fav): ?><input type="hidden" name="preferits" value="1"><?php endif; ?>
    <label class="visually-hidden" for="ex-search">Cerca exercicis</label>
    <?= icon('search', 'icon icon-sm inline-search-icon') ?><input id="ex-search" type="search" name="q" data-filter=".ex-card" autocomplete="off" value="<?= e($q) ?>" placeholder="Cerca un exercici…" maxlength="80">
  </form>
  <div class="head-actions">
    <a class="btn<?= $fav ? ' btn-on' : '' ?>" href="<?= e(url('/exercicis', array_filter(['q' => $q, 'categoria' => $cat, 'preferits' => $fav ? '' : '1']))) ?>" aria-pressed="<?= $fav ? 'true' : 'false' ?>"><?= icon('star', 'icon icon-sm') ?> Preferits</a>
    <?php if ($canManage): ?>
      <a class="btn btn-primary" href="<?= e(url('/exercicis/nou')) ?>"><?= icon('plus', 'icon icon-sm') ?> Nou exercici</a>
    <?php endif; ?>
  </div>
</div>


<?php if (!$exercises): ?>
  <section class="panel">
    <?= component('empty_state', ['icon' => 'cone', 'text' => ($q !== '' || $cat !== '' || $fav) ? 'Cap exercici coincideix amb els filtres.' : 'La biblioteca encara és buida. Crea el primer exercici del club.']) ?>
  </section>
<?php else: ?>
  <div class="ex-grid">
    <?php foreach ($exercises as $x): $c = Ex::cat($x['category']); $m = Ex::media($x);
        $thumb = $m ? ($m['type'] === 'image' ? $m['src'] : ($m['thumb'] ?? null)) : null; ?>
      <article class="ex-card">
        <a class="ex-card-link" href="<?= e(url('/exercicis/' . (int)$x['id'])) ?>">
          <?php if ($thumb): ?><span class="ex-thumb" style="background-image: url('<?= e($thumb) ?>')"><?= $m['type'] === 'youtube' ? icon('video') : '' ?></span>
          <?php elseif ($m && $m['type'] === 'video'): ?><span class="ex-thumb ex-thumb-video"><video src="<?= e($m['src']) ?>#t=0.5" muted preload="metadata" playsinline></video><?= icon('video') ?></span><?php endif; ?>
          <?php if ($c): ?><span class="ex-cat tone-<?= $c[1] ?>"><?= e($c[0]) ?></span><?php endif; ?>
          <h2 class="ex-name"><?= e($x['name']) ?></h2>
        </a>
        <form method="post" action="<?= e(url('/exercicis/' . (int)$x['id'] . '/preferit')) ?>" class="ex-fav">
          <?= csrf_field() ?>
          <input type="hidden" name="back" value="<?= e(substr($self, strlen(url('/')) - 1)) ?>">
          <button type="submit" class="icon-btn<?= (int)$x['favorite'] ? ' is-fav' : '' ?>" aria-label="<?= (int)$x['favorite'] ? 'Treu dels preferits' : 'Afegeix als preferits' ?>" aria-pressed="<?= (int)$x['favorite'] ? 'true' : 'false' ?>"><?= icon('star', 'icon icon-sm') ?></button>
        </form>
      </article>
    <?php endforeach; ?>
  </div>
<?php endif; ?>
