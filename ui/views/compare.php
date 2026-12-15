<?php use LEDSpicerTools\Ui\View; ?>
<?php if (count($folders) < 2): ?>
	<p>Compare needs results of two MAME versions.</p>
<?php else: ?>
	<form method="get">
		<div class="grid">
			<?php foreach (['a' => $a, 'b' => $b] as $field => $selected): ?>
				<select name="<?= $field ?>" onchange="this.form.submit()">
					<?php foreach ($folders as $folder): ?>
						<option <?= $folder === $selected ? 'selected' : '' ?>><?= View::e($folder) ?></option>
					<?php endforeach ?>
				</select>
			<?php endforeach ?>
			<select name="filter" onchange="this.form.submit()">
				<?php foreach (['differ' => 'Differences', 'a' => "Success on $a only", 'b' => "Success on $b only", 'all' => 'Every set'] as $value => $label): ?>
					<option value="<?= $value ?>" <?= $value === $filter ? 'selected' : '' ?>><?= View::e($label) ?></option>
				<?php endforeach ?>
			</select>
		</div>
	</form>
	<form method="post">
		<?php foreach (['a' => $a, 'b' => $b, 'filter' => $filter] as $field => $value): ?>
			<input type="hidden" name="<?= $field ?>" value="<?= View::e($value) ?>">
		<?php endforeach ?>
		<fieldset role="group">
			<input name="name" pattern="[\w.\-]+" placeholder="List name" required>
			<button>Save these <?= $total ?> sets as a list</button>
		</fieldset>
	</form>
	<p><?= $total ?> sets<?= $total > count($rows) ? ', first ' . count($rows) . ' shown' : '' ?>.</p>
	<div class="overflow-auto">
		<table class="striped">
			<thead>
				<tr><th rowspan="2">Set</th><th colspan="4"><?= View::e($a) ?></th><th colspan="4"><?= View::e($b) ?></th></tr>
				<tr><?php for ($side = 0; $side < 2; $side++): ?><th>Result</th><th>Location</th><th>Profile</th><th>Coinage</th><?php endfor ?></tr>
			</thead>
			<tbody>
				<?php foreach ($rows as $set => $sides): ?>
					<tr>
						<td><?= View::e($set) ?><?php if (isset($titles[$set])): ?><br><small><?= View::e($titles[$set]) ?></small><?php endif ?></td>
						<?php foreach ($sides as $side => $summary): ?>
							<?php foreach ($summary as $key => $value): ?>
								<td class="<?= $value !== $sides[1 - $side][$key] ? 'changed' : '' ?>"><?= View::e($value) ?></td>
							<?php endforeach ?>
						<?php endforeach ?>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</div>
<?php endif ?>
