<?php use LEDSpicerTools\Ui\Steps, LEDSpicerTools\Ui\View; ?>
<?php $running = $current !== null ?>
<?php $wait = $running ? 'disabled data-placement="left" data-tooltip="A run is in progress"' : 'data-busy="Starting…"' ?>
<div class="headline">
	<div>
		<h2><?= View::e($headline[0]) ?></h2>
		<p><?= View::e($headline[1]) ?></p>
	</div>
	<?php if ($settings->mame === ''): ?>
		<a href="/settings" role="button">Set the MAME directory</a>
	<?php elseif ($running): ?>
		<a href="/run?name=current" role="button">Open the run</a>
	<?php elseif ($pending): ?>
		<form method="post"><button name="action" value="continue" <?= $wait ?>>Continue: <?= strtolower(implode(', ', array_map(fn(string $step): string => Steps::NAMES[$step], $pending))) ?></button></form>
	<?php endif ?>
</div>
<?php if ($running): ?>
	<article>
		<header>Running: <a href="/run?name=current"><?= View::e($current->title()) ?></a></header>
		<?php $run = $current; require __DIR__ . '/progress.php' ?>
	</article>
<?php endif ?>
<?php if ($seeding !== null): ?>
	<p>Seeding <a href="/seeds"><?= View::e($seeding) ?></a>: it waits for MAME to quit, then for an outcome.</p>
<?php endif ?>
<h3>What do you want to make?</h3>
<div class="choices">
	<?php foreach (Steps::RESULTS as $result => [$label, $use]): ?>
		<?php $on = in_array($result, $settings->results, true) ?>
		<form method="post">
			<input type="hidden" name="action" value="choose">
			<input type="hidden" name="result" value="<?= $result ?>">
			<input type="hidden" name="on" value="<?= $on ? 0 : 1 ?>">
			<label class="<?= $on ? 'chosen' : '' ?>"><input type="checkbox" data-submit autocomplete="off" <?= $on ? 'checked' : '' ?>><span><strong><?= $label ?></strong><small><?= $use ?></small></span></label>
		</form>
	<?php endforeach ?>
</div>
<div class="steps">
	<?php foreach ($rows as $step => $row): ?>
		<div class="step">
			<span class="state <?= $row['state'] ?>"><?= ['done' => 'Done', 'wait' => 'Waiting', 'hand' => 'By hand'][$row['state']] ?></span>
			<strong><?= Steps::NAMES[$step] ?></strong>
			<span><?= View::e($row['text']) ?></span>
			<form method="post" class="inline">
				<input type="hidden" name="step" value="<?= $step ?>">
				<?php if ($step === 'profile'): ?>
					<?php if ($settings->again === 0): ?>
						<button name="action" value="again" class="secondary outline" data-placement="left" data-tooltip="Counts every result so far as missing, until you keep them">Profile everything again</button>
					<?php elseif ($row['state'] === 'wait'): ?>
						<button name="action" value="keep" class="secondary outline" data-placement="left" data-tooltip="Forgets the request: results made before it count again">Keep the old results</button>
					<?php endif ?>
				<?php endif ?>
				<?php if ($row['button'] !== null): ?>
					<?php [$label, $link] = $row['button'] ?>
					<?php if ($link !== null): ?>
						<a href="<?= View::e($link) ?>" role="button" class="secondary outline"><?= $label ?></a>
					<?php else: ?>
						<button name="action" value="step" class="secondary outline" <?= $wait ?>><?= $label ?></button>
					<?php endif ?>
				<?php endif ?>
			</form>
		</div>
	<?php endforeach ?>
</div>
<?php if ($history): ?>
	<?php $last = $history[0] ?>
	<h3>Last run</h3>
	<p><a href="/run?name=<?= View::e($last->name()) ?>"><?= View::e($last->title()) ?></a>, <?= date('Y-m-d H:i', $last->started()) ?>: <?= View::ended($last) ?>.</p>
	<details>
		<summary>All runs</summary>
		<table>
			<thead><tr><th>Started</th><th>Run</th><th>How it ended</th></tr></thead>
			<tbody>
				<?php foreach ($history as $run): ?>
					<tr>
						<td><?= date('Y-m-d H:i', $run->started()) ?></td>
						<td><a href="/run?name=<?= View::e($run->name()) ?>"><?= View::e($run->title()) ?></a></td>
						<td><?= View::ended($run) ?></td>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</details>
<?php endif ?>
