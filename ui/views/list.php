<?php use LEDSpicerTools\Ui\View; ?>
<p><?= count($sets) ?> sets. <a href="/profiler?list=<?= urlencode($name) ?>">Profile this list</a></p>
<form method="post">
	<input type="hidden" name="name" value="<?= View::e($name) ?>">
	<textarea name="sets" rows="20"><?= View::e(implode("\n", $sets)) ?></textarea>
	<div class="inline">
		<button name="action" value="save">Save</button>
		<button name="action" value="delete" class="secondary outline">Delete</button>
	</div>
</form>
