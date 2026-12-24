<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($folder === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php endif ?>
<?php require __DIR__ . '/behind.php' ?>
<?php require __DIR__ . '/outdated.php' ?>
<?php if ($current): ?>
	<article>
		<header>Running: <a href="/run?name=current"><?= View::e($current->title()) ?></a></header>
		<?php $run = $current; require __DIR__ . '/progress.php' ?>
	</article>
<?php else: ?>
	<p>Nothing is running.</p>
<?php endif ?>
<?php if ($cfgDiffer): ?>
	<p class="warning"><a href="/machines?filter=cfg"><?= $cfgDiffer ?> sets</a>: MAME's settings differ from their machine profiles.</p>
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
<?php if ($folder !== null): ?>
	<h2>Results on <?= View::e($folder) ?></h2>
	<?php if (!$counts): ?>
		<p>No results yet.</p>
	<?php else: ?>
		<table>
			<?php foreach ($counts as $result => $count): ?>
				<tr><td><a href="/results?status=<?= urlencode($result) ?>"><?= View::e($result) ?></a></td><td class="number"><?= $count ?></td></tr>
			<?php endforeach ?>
			<tr><th>Total</th><th class="number"><?= array_sum($counts) ?></th></tr>
		</table>
	<?php endif ?>
<?php endif ?>
<?php if ($history): ?>
	<h2>Runs</h2>
	<table>
		<thead><tr><th>Started</th><th>Run</th><th>State</th><th>Exit</th></tr></thead>
		<tbody>
			<?php foreach ($history as $run): ?>
				<tr>
					<td><?= date('Y-m-d H:i', $run->started()) ?></td>
					<td><a href="/run?name=<?= View::e($run->name()) ?>"><?= View::e($run->title()) ?></a></td>
					<td><?= $run->state()->value ?></td>
					<td><?= $run->exitCode() ?></td>
				</tr>
			<?php endforeach ?>
		</tbody>
	</table>
<?php endif ?>
