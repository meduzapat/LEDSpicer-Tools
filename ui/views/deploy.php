<?php use LEDSpicerTools\Ui\Deployer, LEDSpicerTools\Ui\Lists, LEDSpicerTools\Ui\View; ?>
<?php require __DIR__ . '/behind.php' ?>
<p>Copies what the <a href="/list?name=<?= Lists::DEPLOY ?>">Deploy list</a>'s <?= count($sets) ?> sets need into
	<code><?= View::e($settings->deploy) ?></code> (<a href="/settings#deploy">Settings</a>), one directory per part:
	ROMs with their parents, BIOS and devices, CHDs, MAME's own NVRAM and CFG (the Deployment files), every resource
	type, gameData and credits.dat. Files already there and unchanged are kept; files of sets no longer listed go.
	Add sets with <strong>Add to Deploy</strong> on a set's page or on Results.</p>
<form method="post">
	<fieldset>
		<legend>Parts</legend>
		<?php foreach (Deployer::PARTS as $part => $label): ?>
			<label><input type="checkbox" name="parts[<?= $part ?>]" checked> <?= $label ?></label>
		<?php endforeach ?>
		<label data-tooltip="Without it they are copied as published, every set included"><input type="checkbox" name="only"> gameData and credits.dat with only the Deploy list's sets</label>
	</fieldset>
	<button <?= $busy || !$sets ? 'disabled' : '' ?>>Deploy</button>
</form>
<p><small>ROMs end with <code>mame -verifyroms</code> on the copies: sets it calls bad or missing are listed in the run's log.</small></p>
<?php if ($missing !== null): ?>
	<p class="<?= $missing['count'] ? 'warning' : '' ?>">Last deploy: <?= $missing['count'] ?> resources missing, listed in <code><?= View::e($missing['path']) ?></code>.</p>
<?php endif ?>
