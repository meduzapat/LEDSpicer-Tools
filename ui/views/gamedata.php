<?php use LEDSpicerTools\Ui\View; ?>
<form method="post">
	<label>MAME version, with catver.ini in its categorypath
		<select name="version">
			<?php foreach (array_keys($settings->versions) as $folder): ?>
				<option><?= View::e($folder) ?></option>
			<?php endforeach ?>
		</select>
	</label>
	<label>Output file <input name="out" value="<?= View::e($settings->gameData) ?>" required data-pick="file"></label>
	<button>Generate</button>
</form>
<?php if ($written): ?>
	<h2>Last file</h2>
	<p><code><?= View::e($settings->gameData) ?></code>, written <?= date('Y-m-d H:i', $written) ?>. Report: <code><?= View::e($report) ?></code></p>
	<table>
		<thead><tr><th>Report reason</th><th class="number">Sets</th></tr></thead>
		<tbody>
			<?php foreach ($counts as $label => $count): ?>
				<tr><td><a href="/gamedata?reason=<?= urlencode((string) $label) ?>"><?= View::e((string) $label) ?></a></td><td class="number"><?= $count ?></td></tr>
			<?php endforeach ?>
		</tbody>
	</table>
	<?php if ($rows): ?>
		<h3><?= View::e($reason) ?></h3>
		<table class="striped">
			<?php foreach ($rows as [$set, , $detail]): ?>
				<tr><td><?= View::e($set) ?></td><td><?= View::e($detail) ?></td></tr>
			<?php endforeach ?>
		</table>
	<?php endif ?>
<?php endif ?>
