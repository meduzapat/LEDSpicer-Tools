<?php use LEDSpicerTools\Ui\View; ?>
<p><?= $total ?> families with more than one member in <a href="/list?name=<?= urlencode($name) ?>"><?= View::e($name) ?></a>.
	Untick the variants you don't want, open any in MAME to check it, then save.</p>
<form method="get">
	<input type="hidden" name="name" value="<?= View::e($name) ?>">
	<fieldset role="group">
		<select name="picks" onchange="this.form.submit()" aria-label="Picks list">
			<option value="">Keep my picks from a list…</option>
			<?php foreach ($lists as $list): ?>
				<option value="<?= View::e($list) ?>" <?= $picks === $list ? 'selected' : '' ?>><?= View::e($list) ?></option>
			<?php endforeach ?>
		</select>
	</fieldset>
</form>
<?php if ($leaving !== null): ?>
	<form method="post" class="inline">
		<input type="hidden" name="picks" value="<?= View::e($picks) ?>">
		<p>Families <?= View::e($picks) ?> reaches keep only its sets: <?= $leaving ?> sets leave <?= View::e($name) ?>.
			<button name="action" value="picks" <?= $leaving === 0 ? 'disabled' : '' ?>>Keep my picks</button></p>
	</form>
<?php endif ?>
<?php // Open in MAME says here what it did, without reloading the page. ?>
<p id="mame-status" <?= $opened !== null && $opened['open'] ? 'aria-busy="true"' : 'hidden' ?>><?php if ($opened !== null && $opened['open']): ?>MAME is open with <?= View::e($opened['set']) ?>, on a throwaway copy of its Deployment files. Quit with <kbd>Esc</kbd>.<?php endif ?></p>
<?php if ($families): ?>
	<form method="post">
		<div class="overflow-auto">
			<table>
				<tbody>
					<?php foreach ($families as $parent => $members): ?>
						<tr><th colspan="6"><strong><?= View::e($known[$parent]['title'] ?? (string) $parent) ?></strong></th></tr>
						<?php foreach ($members as $set): ?>
							<tr>
								<td class="fit">
									<input type="hidden" name="shown[]" value="<?= View::e($set) ?>">
									<input type="checkbox" name="keep[]" value="<?= View::e($set) ?>" checked aria-label="Keep <?= View::e($set) ?>">
								</td>
								<td class="fit"><?php if (isset($previews[$set])): ?><img src="/preview?set=<?= urlencode($set) ?>" alt="" loading="lazy" style="height: 4rem; max-width: none"><?php endif ?></td>
								<td><a href="<?= View::e(View::set($set)) ?>"><?= View::e($set) ?></a><br><small><?= View::e($known[$set]['title'] ?? '') ?></small></td>
								<td><?= View::e($known[$set]['year'] ?? '') ?><br><small><?= View::e($known[$set]['manufacturer'] ?? '') ?></small></td>
								<td>driver <?= View::e($machines[$set]->driverStatus) ?><?php if (isset($results[$set])): ?><br><small><?= View::e("{$results[$set]['status']}:{$results[$set]['reason']}") ?></small><?php endif ?></td>
								<td class="fit"><button name="action" value="test:<?= View::e($set) ?>" class="secondary outline" data-open data-tooltip="MAME with a throwaway copy of the Deployment files; your ticks stay">Open in MAME</button></td>
							</tr>
						<?php endforeach ?>
					<?php endforeach ?>
				</tbody>
			</table>
		</div>
		<button name="action" value="save" data-tooltip="Unticked sets on this page leave the list">Save this page</button>
	</form>
	<?= View::pager($total) ?>
<?php endif ?>
