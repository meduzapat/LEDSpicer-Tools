<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($folder === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php elseif (!$table): ?>
	<p>No results yet: <a href="/profiler">run the profiler</a>.</p>
<?php else: ?>
	<form method="get">
		<div class="grid">
			<select name="status" onchange="this.form.submit()">
				<option value="">Every status</option>
				<?php foreach ($table->counts() as $result => $count): ?>
					<option value="<?= View::e($result) ?>" <?= $result === $status ? 'selected' : '' ?>><?= View::e("$result ($count)") ?></option>
				<?php endforeach ?>
			</select>
			<input type="search" name="search" value="<?= View::e($search) ?>" data-sets="all" placeholder="Set, family or title">
		</div>
	</form>
	<form method="post">
		<input type="hidden" name="status" value="<?= View::e($status) ?>">
		<input type="hidden" name="search" value="<?= View::e($search) ?>">
		<fieldset role="group">
			<input name="name" pattern="[\w.\-]+" placeholder="List name" required>
			<button name="action" value="save">Save these <?= $total ?> sets as a list</button>
			<button name="action" value="deploy" class="secondary" formnovalidate data-tooltip="Add them to the Deploy list">Add to Deploy</button>
		</fieldset>
	</form>
	<p class="inline"><?= $total ?> sets.
		<a href="/pack?what=results" role="button" class="secondary" data-tooltip="results.tsv and credits.dat of <?= View::e($folder) ?>">Pack</a></p>
	<?php // Columns shown until the Columns menu says otherwise. ?>
	<?php $shown = ['status', 'reason', 'method', 'driver_status', 'coins_per_credit', 'profile', 'start_field', 'start_cost', 'freeplay', 'verified'] ?>
	<div class="overflow-auto">
		<table class="striped" data-columns="results">
			<thead><tr><?php foreach ($table->columns as $column): ?>
				<?= View::heading($column, $column, $column === 'set' ? '' : 'data-column="' . $column . '"' . (in_array($column, $shown, true) ? '' : ' data-hidden')) ?>
			<?php endforeach ?></tr></thead>
			<tbody>
				<?php foreach ($rows as $set => $row): ?>
					<tr>
						<td><a href="<?= View::e(View::set((string) $set)) ?>"><?= View::e((string) $set) ?></a><?php if (isset($titles[$set])): ?><br><small><?= View::e($titles[$set]) ?></small><?php endif ?></td>
						<?php foreach (array_slice($row, 1) as $value): ?><td><?= View::e($value) ?></td><?php endforeach ?>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</div>
	<?= View::pager($total) ?>
<?php endif ?>
