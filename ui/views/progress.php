<?php use LEDSpicerTools\Ui\View; ?>
<?php foreach ($run->progress() as $section => $progress): ?>
	<h4><?= View::e($section) ?> <?= $progress['done'] ?>/<?= $progress['total'] ?></h4>
	<progress value="<?= $progress['done'] ?>" max="<?= $progress['total'] ?>"></progress>
	<p>
		<?php foreach ($progress['counts'] as $result => $count): ?>
			<span class="count"><?= View::e($result) ?> <strong><?= $count ?></strong></span>
		<?php endforeach ?>
	</p>
	<p><small><?= View::e($progress['last']) ?></small></p>
<?php endforeach ?>
