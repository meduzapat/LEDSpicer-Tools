<?php use LEDSpicerTools\Ui\View; ?>
<p>Publish writes a version's <code>credits.dat</code> from its verified results and copies it to the path below.
	Link or copy that file into the coinop plugin's folder of that MAME version.</p>
<?php foreach ($dats as $folder => $dat): ?>
	<article>
		<header><strong><?= View::e($folder) ?></strong></header>
		<p>
			Last written: <?= $dat['written'] ? date('Y-m-d H:i', $dat['written']) : 'never' ?>.
			Published: <?= $dat['published'] ? date('Y-m-d H:i', $dat['published']) : 'never' ?>.
			<?php if ($dat['changes']): ?>
				Last written against published: <?= $dat['changes'][0] ?> lines new, <?= $dat['changes'][1] ?> lines gone.
			<?php endif ?>
		</p>
		<form method="post">
			<input type="hidden" name="folder" value="<?= View::e($folder) ?>">
			<fieldset role="group">
				<input name="path" value="<?= View::e($dat['path']) ?>" required data-pick="file">
				<button>Write and publish</button>
			</fieldset>
		</form>
	</article>
<?php endforeach ?>
