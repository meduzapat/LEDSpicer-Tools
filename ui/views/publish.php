<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($folder === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<p>Publish writes both data files from <?= View::e($folder) ?>: gameData (catver.ini needed, nplayers.ini optional,
		see <a href="/settings">Settings</a>) and <code>credits.dat</code> from the verified results, then copies the dat to
		its path. Link or copy that file into the coinop plugin's folder. Any later change needs a new publish.</p>
	<form method="post">
		<label>gameData file <input name="gamedata" value="<?= View::e($settings->gameData) ?>" required data-pick="file"></label>
		<label>credits.dat path <input name="dat" value="<?= View::e($dat['path']) ?>" required data-pick="file"></label>
		<button>Publish</button>
	</form>
	<p>
		credits.dat last written: <?= $dat['written'] ? date('Y-m-d H:i', $dat['written']) : 'never' ?>.
		Published: <?= $dat['published'] ? date('Y-m-d H:i', $dat['published']) : 'never' ?>.
		<?php if ($dat['changes']): ?>
			Last written against published: <?= $dat['changes'][0] ?> lines new, <?= $dat['changes'][1] ?> lines gone.
		<?php endif ?>
	</p>
	<?php if ($generated): ?>
		<h2>gameData report</h2>
		<p><code><?= View::e($settings->gameData) ?></code>, written <?= date('Y-m-d H:i', $generated) ?>. Report: <code><?= View::e($report) ?></code></p>
		<table>
			<thead><tr><th>Report reason</th><th class="number">Sets</th></tr></thead>
			<tbody>
				<?php foreach ($counts as $label => $count): ?>
					<tr><td><a href="/publish?reason=<?= urlencode((string) $label) ?>"><?= View::e((string) $label) ?></a></td><td class="number"><?= $count ?></td></tr>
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
<?php endif ?>
