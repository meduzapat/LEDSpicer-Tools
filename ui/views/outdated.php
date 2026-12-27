<?php // Seeds newer than their sets' results: the profiler has not seen them yet. ?>
<?php if ($outdated): ?>
	<form method="post" action="/" class="inline">
		<p class="warning"><span data-tooltip="<?= LEDSpicerTools\Ui\View::e(implode(', ', array_slice($outdated, 0, 50))) ?>"><?= count($outdated) ?> set<?= count($outdated) === 1 ? "</span> has" : "s</span> have" ?> a seed newer than their result, or no result yet.
			<button name="action" value="reseeded" class="secondary" <?= $busy ? 'disabled data-tooltip="A run is in progress"' : 'data-busy="Starting…"' ?>>Profile them</button></p>
	</form>
<?php endif ?>
