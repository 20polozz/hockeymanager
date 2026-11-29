<?php
/** @var array|null $ex */
use App\Repositories\ExerciseRepository as Ex;
use App\Core\Upload;
$isEdit = $ex !== null;
$v = function (string $k, string $d = '') use ($ex): string { return form_val($ex, $k, $d); };
$back = $isEdit ? '/exercicis/' . (int)$ex['id'] : '/exercicis';
$current = $isEdit ? Ex::media($ex) : null;
$hasFile = $isEdit && !empty($ex['media_path']);
?>
<div class="form-page">
  <a class="back-link" href="<?= e(url($back)) ?>"><?= icon('chevron-right', 'icon icon-sm flip') ?> <?= $isEdit ? e($ex['name']) : 'Exercicis' ?></a>
  <section class="panel">
    <form class="form" method="post" enctype="multipart/form-data" action="<?= e(url($isEdit ? '/exercicis/' . (int)$ex['id'] : '/exercicis')) ?>" data-media-form data-max-bytes="<?= Upload::serverLimit() ?>">
      <?= csrf_field() ?>
      <label class="field"><span>Nom</span>
        <input type="text" name="name" value="<?= e($v('name')) ?>" required maxlength="120" placeholder="Ex.: Rondo 4x2 amb pressió" autofocus></label>


      <fieldset class="field media-field">
        <legend>Foto o vídeo <small class="muted">(opcional)</small></legend>

        <?php if ($current && $current['type'] !== 'link'): ?>
          <div class="media-current" data-media-current>
            <?php if ($current['type'] === 'image'): ?><img src="<?= e($current['src']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer">
            <?php elseif ($current['type'] === 'video'): ?><video src="<?= e($current['src']) ?>" controls preload="metadata" playsinline></video>
            <?php else: ?><img src="<?= e($current['thumb']) ?>" alt="" loading="lazy" referrerpolicy="no-referrer"><?php endif; ?>
            <?php if ($hasFile): ?>
              <label class="check check-inline"><input type="checkbox" name="remove_media" value="1" data-remove-media><span>Treu aquesta foto o vídeo</span></label>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <div class="media-buttons">
          <label class="media-btn"><input type="file" name="media_file" accept="image/*" capture="environment" data-media-input><?= icon('camera') ?><span>Fes una foto</span></label>
          <label class="media-btn"><input type="file" name="media_file" accept="video/*" capture="environment" data-media-input><?= icon('video') ?><span>Grava un vídeo</span></label>
          <label class="media-btn"><input type="file" name="media_file" accept="image/*,video/*" data-media-input><?= icon('image') ?><span>Tria de la galeria</span></label>
        </div>
        <div class="media-preview" data-media-preview hidden>
          <div data-media-preview-box></div>
          <div class="media-preview-bar"><span class="small muted" data-media-preview-info></span><button type="button" class="btn btn-sm" data-media-clear><?= icon('x', 'icon icon-xs') ?> Treu</button></div>
        </div>
        <p class="small error-text" data-media-error hidden></p>

        <details class="media-link-box"<?= $v('media_url') !== '' ? ' open' : '' ?>>
          <summary class="small">O enganxa un enllaç de YouTube</summary>
          <input type="url" name="media_url" value="<?= e($v('media_url')) ?>" maxlength="500" placeholder="https://www.youtube.com/watch?v=…">
        </details>
      </fieldset>

      <div class="form-actions">
        <button class="btn btn-primary" type="submit" data-media-submit><?= icon('check', 'icon icon-sm') ?> <?= $isEdit ? 'Desa els canvis' : 'Crea l\'exercici' ?></button>
        <a class="btn" href="<?= e(url($back)) ?>">Cancel·la</a>
      </div>
    </form>
  </section>
</div>
