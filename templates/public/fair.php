<p class="fair-eyebrow"><?= e($fair['name']) ?></p>
<h1>Quins estudis t'interessen?</h1>
<p class="intro">Tria una opció per demanar-ne informació.</p>
<ul class="fair-choices">
    <?php foreach ($forms as $f): ?>
        <li><a href="<?= e(path('/f/' . $f['slug'])) ?>"><span><?= e($f['title']) ?></span><span aria-hidden="true">→</span></a></li>
    <?php endforeach; ?>
</ul>
