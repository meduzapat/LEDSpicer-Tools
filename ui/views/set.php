<?php use LEDSpicerTools\Ui\PluginTest; use LEDSpicerTools\Ui\View; ?>
<?php if ($from !== null): ?>
	<p><a href="<?= View::e($from) ?>"><?= View::e(View::back($from)) ?></a></p>
<?php endif ?>
<div class="grid">
	<article>
		<header><strong>Result</strong></header>
		<?php if ($row === null): ?>
			<p>Not profiled on <?= View::e($folder) ?>.</p>
		<?php else: ?>
			<p class="<?= $row['status'] === 'success' ? 'pass' : 'problem' ?>"><?= View::e("$row[status]:$row[reason]") ?><?= $row['status'] === 'success' ? ', verified ' . View::e($row['verified'] ?: 'not yet') : '' ?></p>
		<?php endif ?>
		<form method="post" class="inline">
			<input type="hidden" name="set" value="<?= View::e($set) ?>">
			<button name="action" value="profile" class="secondary" <?= $busy ? 'disabled' : '' ?> data-tooltip="Run the profiler on this set, replacing its result">Profile now</button>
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
		<a href="/plugin?<?= View::e(http_build_query(['set' => $set])) ?>" role="button" class="secondary">Test plugin</a>
	</article>
	<article>
		<header><strong>Discovery</strong></header>
		<p><?= $seed === null ? 'Nothing saved' : 'Saved ' . date('Y-m-d', $seed['date']) . ': ' . implode(' and ', array_keys(array_filter(['NVRAM' => $seed['nvram'] !== null, 'DIP settings' => $seed['cfg']]))) ?><?= $review !== null ? '. Review: ' . View::e($review) : '' ?>.</p>
		<a href="/seeds?<?= View::e(http_build_query(['tab' => 'set', 'set' => $set])) ?>" role="button" class="secondary">Prepare</a>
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
