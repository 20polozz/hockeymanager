<?php /** @var array $t */ $marked = (int)$t['marked']; ?>
<li>
      <a class="session-row" href="<?= e(url('/assistencia/' . (int)$t['id'])) ?>">
        <span class="date-chip">
          <span class="date-chip-month"><?= e(fdate($t['starts_at'], 'monthshort')) ?></span>
          <span class="date-chip-day"><?= e(fdate($t['starts_at'], 'daynum')) ?></span>
        </span>
        <span class="event-body">
          <span class="event-title"><?= e($t['title']) ?></span>
          <span class="event-meta"><span class="team-dot" style="--team: <?= e($t['type'] === 'gimnas' ? '#7c3aed' : $t['color']) ?>"></span><?= $t['type'] === 'gimnas' ? 'Gimnàs · ' : '' ?><?= e($t['team_name']) ?> · <?= e(fdate($t['starts_at'], 'short')) ?> · <?= e(fdate($t['starts_at'], 'time')) ?></span>
        </span>
        <?php if ($marked > 0): ?>
          <span class="session-status ok"><?= icon('check', 'icon icon-xs') ?> <?= (int)$t['attended'] ?>/<?= $marked ?></span>
        <?php else: ?>
          <span class="session-status pending">Pendent</span>
        <?php endif; ?>
        <?= icon('chevron-right', 'icon icon-sm muted') ?>
      </a>
    </li>
