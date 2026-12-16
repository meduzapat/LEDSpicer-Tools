<?php use LEDSpicerTools\Ui\MameDirectory, LEDSpicerTools\Ui\View; ?>
<p>A MAME version is one directory holding the <code>mame</code> binary and its <code>mame.ini</code>. ROM and CHD paths
	in the ini can be absolute; relative ones are inside this directory. A missing <code>mame.ini</code> is created with
	<code>mame -createconfig</code>. Support files (catver.ini, nplayers.ini) live in its category folder: Fetch checks a
	download is the file it claims before replacing the one in place.</p>
<?php foreach ($versions as $folder => $path): ?>
	<article>
		<header><strong><?= View::e($folder) ?></strong> <code><?= View::e($path) ?></code></header>
		<table>
			<?php foreach ($checks[$folder] as [$label, $passed, $detail]): ?>
				<tr><td><?= $passed ? '✔' : '✘' ?></td><td><?= View::e($label) ?></td><td><?= View::e($detail) ?></td></tr>
			<?php endforeach ?>
		</table>
		<form method="post" class="inline">
			<input type="hidden" name="folder" value="<?= View::e($folder) ?>">
			<button name="action" value="prepare" class="secondary">Create missing directories</button>
			<button name="action" value="remove" class="secondary outline">Remove</button>
		</form>
		<form method="post">
			<input type="hidden" name="folder" value="<?= View::e($folder) ?>">
			<fieldset role="group">
				<select name="file" aria-label="Support file">
					<?php foreach (array_keys(MameDirectory::SUPPORT) as $file): ?><option><?= $file ?></option><?php endforeach ?>
				</select>
				<input name="source" required data-pick="file" aria-label="Source" placeholder="URL or file to fetch it from">
				<button name="action" value="fetch" class="secondary">Fetch</button>
			</fieldset>
		</form>
	</article>
<?php endforeach ?>
<form method="post">
	<fieldset role="group">
		<input name="path" placeholder="MAME directory, e.g. /home/user/mame0289" required data-pick="dir">
		<button name="action" value="add">Add</button>
	</fieldset>
</form>
