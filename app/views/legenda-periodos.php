<div class="period-key">
    <?php foreach ($periodNames as $key=>$name): ?>
        <span><i aria-hidden="true" class="series-mark chart-line-<?= $key === 'a' ? 0 : 1 ?>"></i><?= e($name) ?></span>
    <?php endforeach; ?>
</div>
