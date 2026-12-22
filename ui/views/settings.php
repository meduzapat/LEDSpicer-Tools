<?php use LEDSpicerTools\Ui\MameDirectory, LEDSpicerTools\Ui\Settings, LEDSpicerTools\Ui\View; ?>
<form method="post">
	<label for="mame" data-tooltip="The directory holding the mame binary and its mame.ini; a missing mame.ini is created with mame -createconfig">MAME directory</label>
	<fieldset role="group">
		<input name="mame" id="mame" value="<?= View::e($settings->mame) ?>" placeholder="e.g. /home/user/mame0289" data-pick="dir">
	</fieldset>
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
		<label>Rows per page <input name="rows" type="number" min="1" value="<?= $settings->rows ?>" required></label>
		<label>Profiler jobs <input name="jobs" type="number" min="1" value="<?= $settings->jobs ?>" placeholder="CPU count"></label>
	</div>
	<p><small>Working directory: <code><?= View::e($settings->work) ?></code>. Address and port apply on the next start of serve.php.</small></p>
	<button>Save</button>
</form>
<?php if ($mame !== null): ?>
	<h2><?= View::e($folder) ?> <small><code><?= View::e($mame->path) ?></code></small></h2>
	<p>ROM and CHD paths in its <code>mame.ini</code> can be absolute; relative ones are inside the directory. Every tool
		runs MAME from here. Changing to a new MAME version keeps the old one's results: pick them as Hints from on the
		Profiler.</p>
	<table>
		<?php foreach ($mame->check() as [$label, $passed, $detail]): ?>
			<tr><td><?= $passed ? '✔' : '✘' ?></td><td><?= View::e($label) ?></td><td><?= View::e($detail) ?></td></tr>
		<?php endforeach ?>
	</table>
	<form method="post" action="/mame" class="inline">
		<button name="action" value="prepare" class="secondary">Create missing directories</button>
	</form>
	<form method="post" action="/mame">
		<fieldset role="group">
			<select name="file" aria-label="Support file">
				<?php foreach (array_keys(MameDirectory::SUPPORT) as $file): ?><option><?= $file ?></option><?php endforeach ?>
			</select>
			<input name="source" required data-pick="file" aria-label="Source" placeholder="URL or file to fetch it from">
			<button name="action" value="fetch" class="secondary">Fetch</button>
		</fieldset>
		<small>Support files go in MAME's category folder; a download that is not that file is refused and the current one stays.</small>
	</form>
<?php endif ?>
