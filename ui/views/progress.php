<?php use LEDSpicerTools\Ui\Steps, LEDSpicerTools\Ui\View; ?>
<?php if ($steps = $run->steps()): ?>
	<div class="steps">
		<?php foreach ($steps as $step => $how): ?>
			<div class="step"><span class="state <?= $how ?>"><?= ucfirst($how) ?></span><strong><?= Steps::NAMES[$step] ?></strong></div>
		<?php endforeach ?>
	</div>
<?php endif ?>
<?php foreach ($run->progress() as $section => $progress): ?>
	<h4>
		<?= View::e(Steps::NAMES[explode(':', $section)[1] ?? ''] ?? $section) ?> <?= $progress['done'] ?>/<?= $progress['total'] ?>
		<?php if ($progress['elapsed'] !== null): ?>
			<small>
				· elapsed <?= View::duration($progress['elapsed']) ?>
				<?php if ($progress['done'] > 0): ?>
					· <?= number_format($progress['elapsed'] / $progress['done'], 1) ?> s/set
				<?php endif ?>
				<?php if ($progress['left'] !== null): ?>
					· ~<?= View::duration($progress['left']) ?> left (done ≈ <?= date('H:i', time() + $progress['left']) ?>)
				<?php endif ?>
			</small>
		<?php endif ?>
	</h4>
	<?php if ($progress['queue'] !== ''): ?>
		<p><small><?= View::e($progress['queue']) ?></small></p>
	<?php endif ?>
	<progress value="<?= $progress['done'] ?>" max="<?= $progress['total'] ?>"></progress>
	<p>
		<?php foreach ($progress['counts'] as $result => $count): ?>
			<span class="count"><?= View::e($result) ?> <strong><?= $count ?></strong></span>
		<?php endforeach ?>
	</p>
	<p><small><?= View::e($progress['last']) ?></small></p>
<?php endforeach ?>
