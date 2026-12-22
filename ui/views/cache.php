<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($failed === null): ?>
	<article data-reload>
		<p>MAME changed: its machine list is read once and cached, under a minute. This page opens by itself when it is ready.</p>
		<?php if ($total === 0): ?>
			<progress></progress>
			<p><small>MAME is writing its machine list (-listxml)</small></p>
		<?php else: ?>
			<progress value="<?= $read ?>" max="<?= $total ?>"></progress>
			<p><small>Machines read: <?= number_format($read) ?> of <?= number_format($total) ?></small></p>
		<?php endif ?>
	</article>
<?php else: ?>
	<article>
		<p><strong>The cache build failed.</strong></p>
		<pre><?= View::e($failed) ?></pre>
		<form method="post" action="/cache">
			<input type="hidden" name="back" value="<?= View::e($_SERVER['REQUEST_URI']) ?>">
			<button>Retry</button>
		</form>
	</article>
<?php endif ?>
