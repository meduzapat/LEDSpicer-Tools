<?php use LEDSpicerTools\Ui\View; ?>
<p>A list is a file of set names in the working directory, usable by any MAME version and by
	<code>discover.php --sets @file</code>. The results page saves its filtered sets as lists too.</p>
<table>
	<thead><tr><th>List</th><th class="number">Sets</th></tr></thead>
	<tbody>
		<?php foreach ($lists as $name => $count): ?>
			<tr><td><a href="/list?name=<?= urlencode($name) ?>"><?= View::e($name) ?></a></td><td class="number"><?= $count ?></td></tr>
		<?php endforeach ?>
	</tbody>
</table>
<div class="grid">
	<article>
		<header><strong>New list from set names</strong></header>
		<form method="post">
			<input type="hidden" name="source" value="sets">
			<input name="name" pattern="[\w.\-]+" placeholder="List name" aria-label="List name" required>
			<textarea name="sets" rows="4" placeholder="Set names, one per line or separated by commas" aria-label="Sets" required></textarea>
			<button>Create</button>
		</form>
	</article>
	<article>
		<header><strong>Import a list file</strong></header>
		<form method="post" enctype="multipart/form-data">
			<input type="hidden" name="source" value="file">
			<input type="file" name="file" aria-label="List file" required>
			<input name="name" pattern="[\w.\-]+" placeholder="List name (default: the file's name)" aria-label="List name">
			<small>Plain text: set names one per line or separated by spaces or commas; "#" starts a comment.</small>
			<button>Import</button>
		</form>
	</article>
	<?php if ($family): ?>
		<article>
			<header><strong>New list from a family</strong></header>
			<form method="post">
				<input type="hidden" name="source" value="family">
				<input name="name" pattern="[\w.\-]+" placeholder="List name" aria-label="List name" required>
				<input name="key" placeholder="sf2, capcom/cps1.cpp or neogeo" aria-label="Family" required>
				<small>Every set whose name, parent, driver source or BIOS is this.</small>
				<button>Create</button>
			</form>
		</article>
	<?php endif ?>
</div>
