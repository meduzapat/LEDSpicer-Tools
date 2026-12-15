<?php use LEDSpicerTools\Ui\View; ?>
<?php if (!$table): ?>
	<p>No results yet: <a href="/profiler">run the profiler</a>.</p>
<?php else: ?>
	<form method="get">
		<div class="grid">
			<select name="version" onchange="this.form.submit()">
				<?php foreach ($folders as $option): ?>
					<option <?= $option === $folder ? 'selected' : '' ?>><?= View::e($option) ?></option>
				<?php endforeach ?>
			</select>
			<select name="status" onchange="this.form.submit()">
				<option value="">Every status</option>
				<?php foreach ($table->counts() as $result => $count): ?>
					<option value="<?= View::e($result) ?>" <?= $result === $status ? 'selected' : '' ?>><?= View::e("$result ($count)") ?></option>
				<?php endforeach ?>
			</select>
			<input type="search" name="search" value="<?= View::e($search) ?>" placeholder="Set, family or title">
		</div>
	</form>
	<form method="post">
		<input type="hidden" name="version" value="<?= View::e($folder) ?>">
		<input type="hidden" name="status" value="<?= View::e($status) ?>">
		<input type="hidden" name="search" value="<?= View::e($search) ?>">
		<fieldset role="group">
			<input name="name" pattern="[\w.\-]+" placeholder="List name" required>
			<button>Save these <?= $total ?> sets as a list</button>
		</fieldset>
	</form>
	<p><?= $total ?> sets<?= $total > count($rows) ? ', first ' . count($rows) . ' shown' : '' ?>.</p>
	<div class="overflow-auto">
		<table class="striped">
			<thead><tr><?php foreach ($table->columns as $column): ?><th><?= View::e($column) ?></th><?php endforeach ?></tr></thead>
			<tbody>
				<?php foreach ($rows as $set => $row): ?>
					<tr>
						<td><a href="/set?version=<?= View::e($folder) ?>&amp;set=<?= urlencode((string) $set) ?>"><?= View::e((string) $set) ?></a><?php if (isset($titles[$set])): ?><br><small><?= View::e($titles[$set]) ?></small><?php endif ?></td>
						<?php foreach (array_slice($row, 1) as $value): ?><td><?= View::e($value) ?></td><?php endforeach ?>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</div>
<?php endif ?>
