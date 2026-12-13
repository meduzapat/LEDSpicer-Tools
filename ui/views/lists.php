<?php use LEDSpicerTools\Ui\View; ?>
<p>A list is a file of set names in the working directory, usable by every MAME version and by
	<code>discover.php --sets @file</code>. The results and compare pages save their filtered sets as lists too.</p>
<table>
	<thead><tr><th>List</th><th class="number">Sets</th></tr></thead>
	<tbody>
		<?php foreach ($lists as $name => $count): ?>
			<tr><td><a href="/list?name=<?= urlencode($name) ?>"><?= View::e($name) ?></a></td><td class="number"><?= $count ?></td></tr>
		<?php endforeach ?>
	</tbody>
</table>
<h2>New list</h2>
<form method="post">
	<label>Name <input name="name" pattern="[\w.\-]+" required></label>
	<label><input type="radio" name="source" value="sets" checked> Sets
		<textarea name="sets" rows="4" placeholder="One per line, or separated by commas"></textarea>
	</label>
	<?php if ($indexes): ?>
		<label><input type="radio" name="source" value="family"> Family: every set whose name, parent, driver source or BIOS is</label>
		<div class="grid">
			<select name="version">
				<?php foreach ($indexes as $folder): ?><option><?= View::e($folder) ?></option><?php endforeach ?>
			</select>
			<input name="key" placeholder="e.g. sf2, capcom/cps1.cpp, neogeo">
		</div>
	<?php endif ?>
	<button>Create</button>
</form>
