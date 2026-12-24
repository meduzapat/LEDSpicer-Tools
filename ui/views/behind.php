<?php use LEDSpicerTools\Ui\View; ?>
<?php // Pages using published files warn when Publish is behind. ?>
<?php if ($behind): ?>
	<form method="post" action="/publish" class="inline">
		<p class="warning">Published files are behind: <?= View::e(implode('; ', $behind)) ?>.
			<button class="secondary" data-busy="Starting…" data-tooltip="Publish gameData and credits.dat to the paths on the Publish page">Publish now</button> <a href="/publish">Publish page →</a></p>
	</form>
<?php endif ?>
