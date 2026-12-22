<?php use LEDSpicerTools\Ui\View; ?>
<p><?= count($sets) ?> sets. <a href="/profiler?list=<?= urlencode($name) ?>">Profile this list</a> · <a href="/list/prune?name=<?= urlencode($name) ?>">Prune clones</a></p>
<?php if ($unknown): ?>
	<p><small><?= count($unknown) ?> not in <?= View::e($folder) ?>, kept for other versions: <?= View::e(implode(', ', $unknown)) ?></small></p>
<?php endif ?>
<form method="post">
	<input type="hidden" name="name" value="<?= View::e($name) ?>">
	<textarea name="sets" rows="20"><?= View::e(implode("\n", $sets)) ?></textarea>
	<div class="inline">
		<button name="action" value="save">Save</button>
		<button name="action" value="delete" class="secondary outline">Delete</button>
	</div>
</form>
