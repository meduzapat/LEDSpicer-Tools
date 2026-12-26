<?php use LEDSpicerTools\Ui\PluginTest; use LEDSpicerTools\Ui\View; ?>
<?php if ($from !== null): ?>
	<p><a href="<?= View::e($from) ?>"><?= View::e(View::back($from)) ?></a></p>
<?php endif ?>
<?php // Pages these buttons open come back here when their work is done. ?>
<?php $here = View::e(View::here()) ?>
<div class="grid hub">
	<article>
		<header><strong>Result</strong></header>
		<?php if ($row === null): ?>
			<p>Not profiled on <?= View::e($folder) ?>.</p>
		<?php else: ?>
			<p class="<?= $row['status'] === 'success' ? 'pass' : 'problem' ?>"><?= View::e($row['status'] . ($row['reason'] === '' ? '' : ":$row[reason]")) ?><?= $row['status'] === 'success' ? ', verified ' . View::e($row['verified'] ?: 'not yet') : '' ?></p>
			<?php if ($game !== null): ?>
				<p class="<?= $game['status'] === 'success' ? 'pass' : 'problem' ?>" data-tooltip="The byte that tells attract from play, credits.dat game=">Game state: <?= View::e($game['status'] === 'success'
					? "$game[cpu] $game[space] $game[address], idle $game[idle], playing $game[playing]" : $game['status'] . ($game['reason'] === '' ? '' : ":$game[reason]")) ?></p>
			<?php elseif ($row['verified'] === 'yes'): ?>
				<p>Game state not searched yet.</p>
			<?php endif ?>
		<?php endif ?>
		<form method="post" class="inline">
			<input type="hidden" name="set" value="<?= View::e($set) ?>">
			<button name="action" value="profile" class="secondary" <?= $busy ? 'disabled' : '' ?> data-tooltip="Run the profiler on this set, replacing its result">Profile now</button>
			<?php if ($row !== null): ?>
				<button name="action" value="forget" class="secondary outline" <?= $busy ? 'disabled' : '' ?> data-tooltip="Drop this result so the next run searches afresh instead of trying the old counter first. A bad parent row, or one in Hints from, can still bring it back">Forget result</button>
			<?php endif ?>
			<button name="action" value="<?= $deploy ? 'undeploy' : 'deploy' ?>" class="secondary outline" data-tooltip="The Deploy list: the sets the Deploy page copies"><?= $deploy ? 'Remove from Deploy' : 'Add to Deploy' ?></button>
		</form>
	</article>
	<article>
		<header><strong>Plugin test</strong></header>
		<?php if ($test === null): ?>
			<p>Not tested.</p>
		<?php else: ?>
			<p class="<?= $test['result'] === 'pass' ? 'pass' : 'problem' ?>"><?= View::e($test['result']) ?>, <?= View::e($test['date']) ?><?= $test['by'] === 'auto' ? ' (auto)' : '' ?></p>
			<?php $failed = array_filter($test['outcomes'], fn(string $code): bool => $code !== 'pass') ?>
			<?php if ($failed): ?>
				<ul><?php foreach ($failed as $key => $code): ?><li class="problem"><?= View::e(PluginTest::label($key)) ?>: <?= View::e(PluginTest::outcome($key, $code)) ?></li><?php endforeach ?></ul>
			<?php endif ?>
			<?php if ($test['notes'] !== ''): ?><p><small><?= View::e($test['notes']) ?></small></p><?php endif ?>
		<?php endif ?>
		<form method="post" action="/plugin">
			<input type="hidden" name="set" value="<?= View::e($set) ?>"><input type="hidden" name="back" value="<?= $here ?>">
			<button name="action" value="launch" class="secondary" data-busy="Opening MAME…" data-tooltip="Opens the test at once; Save or Skip comes back here">Test plugin</button>
		</form>
	</article>
	<article>
		<header><strong>Discovery</strong></header>
		<p><?= $seed === null ? 'Nothing saved' : 'Saved ' . date('Y-m-d', $seed['date']) . ': ' . implode(' and ', array_keys(array_filter(['NVRAM' => $seed['nvram'] !== null, 'DIP settings' => $seed['cfg']]))) ?><?= $review !== null ? '. Review: ' . View::e($review) : '' ?>.</p>
		<form method="post" action="/seeds">
			<input type="hidden" name="tab" value="set"><input type="hidden" name="set" value="<?= View::e($set) ?>"><input type="hidden" name="back" value="<?= $here ?>">
			<button name="action" value="<?= $seed === null ? 'open' : 'open_seed' ?>" class="secondary" data-busy="Opening MAME…" data-tooltip="Opens MAME at once<?= $seed === null ? '' : ' with what is saved' ?>; the outcome comes back here">Prepare</button>
		</form>
	</article>
	<?php if ($machines !== null): ?>
		<article>
			<header><strong>Machine</strong></header>
			<p>Now: <?= View::e(View::shape($machines->current($set))) ?>.<br>Factory: <?= View::e(View::shape($machines->factory($set))) ?>.</p>
			<a href="/machines?<?= View::e(http_build_query(['search' => $set, 'set' => $set])) ?>" role="button" class="secondary">Machine profile</a>
		</article>
	<?php endif ?>
</div>
<?php if ($row !== null): ?>
	<details open>
		<summary>All columns</summary>
		<table>
			<?php foreach ($row as $column => $value): ?>
				<tr><th><?= View::e($column) ?></th><td><?= View::e($value) ?></td></tr>
			<?php endforeach ?>
		</table>
	</details>
<?php endif ?>
<?php if ($log !== null): ?>
	<h2>Log</h2>
	<pre><?= View::e($log) ?></pre>
<?php endif ?>
