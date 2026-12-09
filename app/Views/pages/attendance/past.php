<?php
/** @var array $teams @var int $team @var array $months @var bool $pending */
$names = ['gener', 'febrer', 'març', 'abril', 'maig', 'juny', 'juliol', 'agost', 'setembre', 'octubre', 'novembre', 'desembre'];
$q = $team ? ['equip' => $team] : [];
?>
<?= App\Core\View::partial('pages/attendance/_tabs', ['tab' => 'past', 'team' => $team]) ?>
<?= component('team_chips', ['teams' => $teams, 'active' => $team, 'path' => '/assistencia/passats', 'query' => $pending ? ['estat' => 'pendents'] : []]) ?>

<nav class="filter-chips" aria-label="Filtra per estat">
  <a class="chip<?= !$pending ? ' is-active' : '' ?>" href="<?= e(url('/assistencia/passats', $q)) ?>">Tots</a>
  <a class="chip<?= $pending ? ' is-active' : '' ?>" href="<?= e(url('/assistencia/passats', $q + ['estat' => 'pendents'])) ?>">Sense llista</a>
</nav>

<?php if (!$months): ?>
  <section class="panel">
    <?= component('empty_state', ['icon' => $pending ? 'check' : 'calendar', 'text' => $pending ? 'Tot al dia: no hi ha cap llista pendent.' : 'Encara no hi ha entrenaments passats.']) ?>
  </section>
<?php endif; ?>

<?php foreach ($months as $ym => $list): ?>
  <section class="panel">
    <?= component('panel_head', ['title' => ucfirst($names[(int)substr($ym, 5, 2) - 1]) . ' ' . substr($ym, 0, 4)]) ?>
    <ul class="session-list"><?php foreach ($list as $t) { echo App\Core\View::partial('pages/attendance/_row', ['t' => $t]); } ?></ul>
  </section>
<?php endforeach; ?>
