<?php /** @var string $model @var bool|null $canDelete */ use App\Services\DeepSeek; ?>
<form class="form ai-key-form" method="post" action="<?= e(url('/ia/clau')) ?>" autocomplete="off">
  <?= csrf_field() ?>
  <div class="field-row">
    <label class="field"><span>Clau d'API de DeepSeek</span>
      <input type="password" name="api_key" placeholder="sk-…" autocomplete="off" spellcheck="false"<?= DeepSeek::configured() ? '' : ' required' ?>></label>
    <label class="field"><span>Model</span>
      <select name="model">
        <?php foreach (DeepSeek::MODELS as $k => $label): ?>
          <option value="<?= e($k) ?>"<?= $k === $model ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
      </select></label>
  </div>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit"><?= icon('check', 'icon icon-sm') ?> Desa</button>
    <?php if (!empty($canDelete)): ?>
      <button class="btn" type="submit" name="esborra" value="1" formnovalidate><?= icon('trash', 'icon icon-sm') ?> Esborra la clau</button>
    <?php endif; ?>
  </div>
</form>
