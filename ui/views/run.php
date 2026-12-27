<?php use LEDSpicerTools\Ui\View; ?>
<?php $state = $run->state()->value ?>
<p><a href="<?= View::e($run->from()) ?>"><?= View::e(View::back($run->from())) ?></a></p>
<p>Started <?= date('Y-m-d H:i', $run->started()) ?>, <strong id="state"><?= $state ?></strong><?= $run->exitCode() !== null ? ', exit ' . $run->exitCode() : '' ?>.</p>
<form method="post" class="inline">
	<input type="hidden" name="name" value="<?= View::e($run->name()) ?>">
	<?php if ($state === 'running'): ?>
		<button name="action" value="stop">Stop</button>
	<?php elseif ($run->steps() && $run->exitCode() !== 0): ?>
		<a href="/" role="button" data-tooltip="Home continues with what is left">Go on from Home</a>
	<?php else: ?>
		<button name="action" value="rerun" <?= $busy && $run->name() !== 'current' ? 'disabled' : '' ?>>Rerun</button>
	<?php endif ?>
	<?php if ($run->name() !== 'current'): ?>
		<button name="action" value="delete" class="secondary outline">Delete</button>
	<?php endif ?>
	<a href="/run/pack?name=<?= View::e($run->name()) ?>" role="button" class="secondary">Pack</a>
</form>
<div id="progress"><?php require __DIR__ . '/progress.php' ?></div>
<details>
	<summary>Command</summary>
	<p>What this run does, to paste in a terminal. <button type="button" id="copy" class="secondary">Copy as command</button></p>
	<pre id="command"><?= View::e($run->command()) ?></pre>
</details>
<?php $log = $run->log() ?>
<p><small>Last <?= View::TAIL ?> lines. <a href="/run/full?name=<?= View::e($run->name()) ?>" target="_blank">Full log</a></small></p>
<pre id="log" data-run="<?= View::e($run->name()) ?>" data-offset="<?= strlen($log) ?>" data-state="<?= $state ?>" data-tail="<?= View::TAIL ?>"><?= View::e(View::tail($log)) ?></pre>
