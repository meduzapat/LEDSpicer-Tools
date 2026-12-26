<?php use LEDSpicerTools\Ui\MameDirectory, LEDSpicerTools\Ui\Pack, LEDSpicerTools\Ui\Resources, LEDSpicerTools\Ui\Settings, LEDSpicerTools\Ui\View; ?>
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
	<fieldset>
		<legend data-tooltip="Deployment only: Machines and gameData. The profiler always tries a set's most">Cabinet</legend>
		<div class="grid">
			<label data-tooltip="Sets take the most players up to this; empty: their factory setting">Most players <input name="players" type="number" min="1" value="<?= $settings->players ?: '' ?>" placeholder="No cap"></label>
			<label data-tooltip="Sets take the most coin slots up to this; empty: their factory setting">Most coin slots <input name="slots" type="number" min="1" value="<?= $settings->slots ?: '' ?>" placeholder="No cap"></label>
			<label data-tooltip="Coins/credits, or free: sets that offer it take it, the rest keep their factory coinage">Coinage <input name="coinage" list="coinages" value="<?= View::e($settings->coinage) ?>" pattern="\d+/\d+|free" placeholder="Factory"></label>
			<datalist id="coinages"><option value="1/1"><option value="2/1"><option value="1/2"><option value="free"></datalist>
		</div>
	</fieldset>
	<p><small>Working directory: <code><?= View::e($settings->work) ?></code>. Address and port apply on the next start of serve.php.</small></p>
	<button>Save</button>
</form>
<h2 id="deploy">Deploy</h2>
<form method="post" action="/settings/deploy">
	<label for="deploy-directory">Deploy directory</label>
	<fieldset role="group">
		<input name="deploy" id="deploy-directory" value="<?= View::e($settings->deploy) ?>" required data-pick="dir">
		<button name="action" value="save">Save</button>
	</fieldset>
	<p><small>Resources: for each set and type, Deploy copies <code>&lt;set&gt;.*</code> and <code>&lt;set&gt;/</code> from the
		first source holding any. A source missing when Deploy runs is skipped.</small></p>
	<?php foreach ([...$resources, ['', '']] as $index => [$type, $source]): ?>
		<fieldset role="group">
			<select name="type[]" aria-label="Resource type">
				<?php foreach (Resources::TYPES as $option): ?><option <?= $option === $type ? 'selected' : '' ?>><?= $option ?></option><?php endforeach ?>
			</select>
			<input name="source[]" value="<?= View::e($source) ?>" data-pick="dir" placeholder="Source directory" aria-label="Source">
			<?php if ($source === ''): ?>
				<button name="action" value="add" class="secondary">Add</button>
			<?php else: ?>
				<button name="action" value="delete:<?= $index ?>" class="danger outline">Delete</button>
			<?php endif ?>
		</fieldset>
	<?php endforeach ?>
</form>
<h2 id="pack">Setup pack</h2>
<p>This cabinet's setup as one file, to apply to the next cabinets: cabinet settings, Machines, ignore, overrides,
	tuning, seeding guide, lists and seeds. Paths, login and Deploy resources stay with each computer; after an import,
	Bring up to date on the Dashboard profiles and publishes.</p>
<p><a href="/settings/pack" role="button" class="secondary" data-tooltip="Downloads this setup as a .tar.xz">Export</a></p>
<form method="post" action="/settings/pack">
	<label for="pack-file">Import, replacing this setup</label>
	<fieldset role="group">
		<input name="pack" id="pack-file" required data-pick="file" placeholder="Setup pack (.tar.xz)">
		<button <?= $busy ? 'disabled data-tooltip="A run is in progress"' : 'data-busy="Starting…"' ?>>Import</button>
	</fieldset>
	<small>The current setup is saved first as <code><?= View::e("$settings->work/" . Pack::BACKUP) ?></code>: importing it brings it back.</small>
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
