<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($folder === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<p>Publish writes the data files from <?= View::e($folder) ?>: gameData (catver.ini needed, nplayers.ini optional,
		see <a href="/settings">Settings</a>) and <code>credits.dat</code> from the verified results, then copies the dat to
		its path. Link or copy that file into the coinop plugin's folder. Any later change needs a new publish.</p>
	<form method="post">
		<label>gameData file <input name="gamedata" value="<?= View::e($settings->gameData) ?>" required data-pick="file"></label>
		<label>credits.dat path <input name="dat" value="<?= View::e($dat['path']) ?>" required data-pick="file"></label>
		<div class="inline">
			<button name="files" value="gamedata,dat">Publish both</button>
			<button name="files" value="gamedata" class="secondary">Only gameData</button>
			<button name="files" value="dat" class="secondary">Only credits.dat</button>
		</div>
	</form>
	<?php if ($short): ?>
		<details>
			<summary class="warning"><?= count($short) ?> sets have fewer players in their results than gameData publishes: profile them again with those players</summary>
			<table class="striped">
				<thead><tr><th>Set</th><th class="number">Results</th><th class="number">gameData</th></tr></thead>
				<tbody>
					<?php foreach (View::page($short, 'short') as $set => [$proven, $published]): ?>
						<tr><td><a href="<?= View::e(View::set((string) $set)) ?>"><?= View::e((string) $set) ?></a></td><td class="number"><?= $proven ?></td><td class="number"><?= $published ?></td></tr>
					<?php endforeach ?>
				</tbody>
			</table>
			<?= View::pager(count($short), 'short') ?>
		</details>
	<?php endif ?>
	<?php if ($cfgDiffer): ?>
		<p class="warning"><?= $cfgDiffer ?> sets run in MAME with settings other than their <a href="/machines?filter=cfg">machine profiles</a>:
			gameData describes the profile, MAME plays its cfg.</p>
	<?php endif ?>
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
				<?php foreach (View::page($rows) as [$set, , $detail]): ?>
					<tr><td><?= View::e($set) ?></td><td><?= View::e($detail) ?></td></tr>
				<?php endforeach ?>
			</table>
			<?= View::pager(count($rows)) ?>
		<?php endif ?>
	<?php endif ?>
<?php endif ?>
