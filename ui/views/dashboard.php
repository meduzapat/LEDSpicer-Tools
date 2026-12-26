<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($folder === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php endif ?>
<?php if ($folder !== null): ?>
	<h2>To do</h2>
	<?php if (!$todo): ?>
		<p>Nothing needs you.</p>
	<?php else: ?>
		<form method="post" class="inline">
			<button name="action" value="update" <?= $busy ? 'disabled data-tooltip="A run is in progress"'
				: 'data-busy="Starting…" data-tooltip="One run: profile and verify the sets with newer seeds, search their game state, publish gameData and credits.dat, then plugin test those sets"' ?>>Bring up to date</button>
		</form>
		<table>
			<?php foreach ($todo as $item): ?>
				<tr>
					<td><a href="<?= View::e($item['link']) ?>"><?= View::e($item['label']) ?></a></td>
					<td class="number"><?= $item['count'] ?></td>
					<td><?php if ($item['action'] !== null): ?>
						<?php [$url, $action, $button] = $item['action'] ?>
						<form method="post" action="<?= $url ?>" class="inline"><button name="action" value="<?= $action ?>" class="secondary" <?= $busy ? 'disabled data-tooltip="A run is in progress"' : 'data-busy="Starting…"' ?>><?= View::e($button) ?></button></form>
					<?php endif ?></td>
				</tr>
			<?php endforeach ?>
		</table>
	<?php endif ?>
<?php endif ?>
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
