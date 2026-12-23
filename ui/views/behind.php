<?php use LEDSpicerTools\Ui\View; ?>
<?php // Pages using published files warn when Publish is behind. ?>
<?php if ($behind): ?>
	<p class="warning">Published files are behind: <?= View::e(implode('; ', $behind)) ?>. <a href="/publish">Publish →</a></p>
<?php endif ?>
