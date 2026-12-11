<?php if (! empty($members)): ?>
<?php
// The lineup is sorted online, away, offline: past eight plates the rest fold into a count so the strip
// never crowds the filter box off the header row.
$shown = array_slice($members, 0, 8);
$rest = array_slice($members, 8);
?>
<div class="presence-strip" data-project-id="<?= (int) $project_id ?>" aria-label="<?= t('Project members online status') ?>">
    <?php foreach ($shown as $m): ?>
        <?php $label = $this->text->e($m['name'].' — '.t($m['state'])) ?>
        <span class="presence-plate"
              role="img"
              aria-label="<?= $label ?>"
              data-user-id="<?= (int) $m['user_id'] ?>"
              data-presence="<?= $this->text->e($m['state']) ?>"
              data-bot="<?= $m['is_bot'] ? 1 : 0 ?>"
              data-self="<?= $m['is_self'] ? 1 : 0 ?>"
              title="<?= $label ?>">
            <?= $this->avatar->small($m['user_id'], $m['username'], $m['name'], $m['email'], $m['avatar_path']) ?>
            <?php if ($m['is_bot']): ?><span class="presence-bot" aria-label="<?= t('Agent') ?>"><?= t('BOT') ?></span><?php endif ?>
        </span>
    <?php endforeach ?>
    <?php if ($rest !== []): ?>
        <small title="<?= $this->text->e(implode(', ', array_column($rest, 'name'))) ?>">+<?= count($rest) ?></small>
    <?php endif ?>
</div>
<?php endif ?>
