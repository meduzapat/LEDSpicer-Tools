<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($current): ?>
	<article>
		<header>Running: <a href="/run?name=current"><?= View::e($current->title()) ?></a></header>
		<?php $run = $current; require __DIR__ . '/progress.php' ?>
	</article>
<?php else: ?>
	<p>Nothing is running.</p>
<?php endif ?>
<?php if ($seeding !== null): ?>
	<p>Seeding <a href="/seeds"><?= View::e($seeding) ?></a>: it waits for MAME to quit, then for an outcome.</p>
<?php endif ?>
<?php if ($archived): ?>
	<article>
		<header>Ended since the last visit, <?= $archived->state()->value ?><?= $archived->exitCode() !== null ? ', exit ' . $archived->exitCode() : '' ?>:
			<a href="/run?name=<?= View::e($archived->name()) ?>"><?= View::e($archived->title()) ?></a></header>
		<?php $run = $archived; require __DIR__ . '/progress.php' ?>
	</article>
<?php endif ?>
<h2>Results</h2>
<?php if (!$counts): ?>
	<p>No results yet.</p>
<?php endif ?>
<?php foreach ($counts as $folder => $results): ?>
	<details>
		<summary><a href="/results?version=<?= View::e($folder) ?>"><?= View::e($folder) ?></a>: <?= array_sum($results) ?> sets</summary>
		<table>
			<?php foreach ($results as $result => $count): ?>
				<tr><td><a href="/results?version=<?= View::e($folder) ?>&amp;status=<?= urlencode($result) ?>"><?= View::e($result) ?></a></td><td class="number"><?= $count ?></td></tr>
			<?php endforeach ?>
		</table>
	</details>
<?php endforeach ?>
