<?php use LEDSpicerTools\Ui\View; ?>
<p><?= count($sets) ?> sets. <a href="/profiler?list=<?= urlencode($name) ?>">Profile this list</a> · <a href="/list/prune?name=<?= urlencode($name) ?>">Prune clones</a></p>
<?php if ($candidates): ?>
	<article>
		<header><strong><?= count($candidates) ?> not in <?= View::e($folder) ?></strong>: renamed, removed or misspelled. Keep a name for another MAME version, replace it or remove it.</header>
		<form method="post">
			<input type="hidden" name="name" value="<?= View::e($name) ?>">
			<table>
				<tbody>
					<?php foreach ($candidates as $set => $close): ?>
						<tr>
							<th class="fit"><?= View::e((string) $set) ?></th>
							<td class="choices">
								<?php $field = 'choice[' . View::e((string) $set) . ']' ?>
								<label><input type="radio" name="<?= $field ?>" value="keep" checked> Keep</label>
								<?php foreach ($close as $candidate): ?>
									<label data-tooltip="<?= View::e($titles[$candidate]) ?>"><input type="radio" name="<?= $field ?>" value="<?= View::e($candidate) ?>"> <?= View::e($candidate) ?></label>
								<?php endforeach ?>
								<label><input type="radio" name="<?= $field ?>" value="remove"> Remove</label>
								<label><input type="radio" name="<?= $field ?>" value="other"> Other
									<input name="other[<?= View::e((string) $set) ?>]" data-sets="all" placeholder="Set name" aria-label="Other set for <?= View::e((string) $set) ?>"
										onfocus="this.closest('label').querySelector('[type=radio]').checked = true"></label>
							</td>
						</tr>
					<?php endforeach ?>
				</tbody>
			</table>
			<button name="action" value="review">Apply</button>
		</form>
	</article>
<?php endif ?>
<form method="post">
	<input type="hidden" name="name" value="<?= View::e($name) ?>">
	<textarea name="sets" rows="20"><?= View::e(implode("\n", $sets)) ?></textarea>
	<div class="inline">
		<button name="action" value="save">Save</button>
		<button name="action" value="delete" class="secondary outline">Delete</button>
	</div>
</form>
