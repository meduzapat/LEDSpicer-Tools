<?php use LEDSpicerTools\Ui\View; ?>
<form method="post">
	<div class="grid">
		<label>Listen address <input name="host" value="<?= View::e($settings->host) ?>" required></label>
		<label>Port <input name="port" type="number" min="1" max="65535" value="<?= $settings->port ?>" required></label>
	</div>
	<label>Runs kept in the history <input name="keep_runs" type="number" min="1" value="<?= $settings->keepRuns ?>" required></label>
	<p><small>Working directory: <code><?= View::e($settings->work) ?></code>. Address and port apply on the next start of serve.php.</small></p>
	<button>Save</button>
</form>
