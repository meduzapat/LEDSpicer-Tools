<?php use LEDSpicerTools\Ui\Settings, LEDSpicerTools\Ui\View; ?>
<form method="post">
	<div class="grid">
		<label>Listen address <input name="host" id="host" value="<?= View::e($settings->host) ?>" required></label>
		<label>Port <input name="port" type="number" min="1" max="65535" value="<?= $settings->port ?>" required></label>
	</div>
	<?php $loopback = Settings::loopback($settings->host) ?>
	<fieldset id="login" <?= $loopback ? 'hidden disabled' : '' ?>>
		<p><small>Other computers on your network can open this page. Set a username and password to make them log in;
			leave the username empty to let everyone in. This computer never asks.</small></p>
		<div class="grid">
			<label>Username <input name="user" value="<?= View::e($settings->user) ?>" pattern="[\w.\-]+" autocomplete="username"></label>
			<label>Password <input name="password" type="password" autocomplete="new-password"
				placeholder="<?= $settings->password === '' ? '' : 'Saved; type to change' ?>"></label>
		</div>
	</fieldset>
	<div class="grid">
		<label>Runs kept in the history <input name="keep_runs" type="number" min="1" value="<?= $settings->keepRuns ?>" required></label>
		<label>Profiler jobs <input name="jobs" type="number" min="1" value="<?= $settings->jobs ?>" placeholder="CPU count"></label>
	</div>
	<p><small>Working directory: <code><?= View::e($settings->work) ?></code>. Address and port apply on the next start of serve.php.</small></p>
	<button>Save</button>
</form>
