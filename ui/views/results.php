<?php use LEDSpicerTools\Ui\Lists, LEDSpicerTools\Ui\View; ?>
<?php if ($folder === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<form method="get">
		<div class="grid">
			<select name="source" onchange="this.form.submit()" data-tooltip="The sets to show">
				<?php if ($table): ?><option value="results" <?= $source === 'results' ? 'selected' : '' ?>>Results</option><?php endif ?>
				<option value="romset" <?= $source === 'romset' ? 'selected' : '' ?>>ROM set: what the rompath holds</option>
				<?php foreach ($pickers as $name => $count): ?>
					<option value="<?= View::e($name) ?>" <?= $source === $name ? 'selected' : '' ?>><?= View::e(Lists::label($name) . " ($count)") ?></option>
				<?php endforeach ?>
			</select>
			<?php if ($table): ?>
				<select name="status" onchange="this.form.submit()">
					<option value="">Every status</option>
					<?php foreach ($table->counts() as $result => $count): ?>
						<option value="<?= View::e($result) ?>" <?= $result === $status ? 'selected' : '' ?>><?= View::e("$result ($count)") ?></option>
					<?php endforeach ?>
				</select>
			<?php endif ?>
			<?php if ($games): ?>
				<select name="game" onchange="this.form.submit()" data-tooltip="The game state search: the byte that tells attract from play">
					<option value="">Every game state</option>
					<option value="none" <?= $game === 'none' ? 'selected' : '' ?>>No game state result</option>
					<?php foreach ($games as $result => $count): ?>
						<option value="<?= View::e($result) ?>" <?= $result === $game ? 'selected' : '' ?>><?= View::e("Game $result ($count)") ?></option>
					<?php endforeach ?>
				</select>
			<?php endif ?>
			<input type="search" name="search" value="<?= View::e($search) ?>" data-sets="all" placeholder="Set, family or title">
		</div>
		<?php $v = $filter->values ?>
		<details <?= array_filter($v, 'strlen') ? 'open' : '' ?>>
			<summary>Filters</summary>
			<div class="grid">
				<input name="category" list="categories" value="<?= View::e($v['category']) ?>" placeholder="Category starts with" <?= $categories ? 'data-tooltip="Category starts with"' : 'disabled data-tooltip="No catver.ini"' ?>>
				<datalist id="categories"><?php foreach ($categories as $category): ?><option value="<?= View::e($category) ?>"><?php endforeach ?></datalist>
				<input name="from" value="<?= View::e($v['from']) ?>" pattern="\d{4}" placeholder="Year from" data-tooltip="Year from">
				<input name="to" value="<?= View::e($v['to']) ?>" pattern="\d{4}" placeholder="Year to" data-tooltip="Year to">
				<input name="manufacturer" value="<?= View::e($v['manufacturer']) ?>" placeholder="Manufacturer contains" data-tooltip="Manufacturer contains">
			</div>
			<div class="grid">
				<select name="driver">
					<option value="">Any driver status</option>
					<?php foreach (LEDSpicerTools\MameCredits\Machine::STATUSES as $driver): ?>
						<option value="<?= $driver ?>" <?= $v['driver'] === $driver ? 'selected' : '' ?>><?= $driver === 'good' ? 'Driver good' : "Driver $driver or better" ?></option>
					<?php endforeach ?>
				</select>
				<select name="list_mode">
					<option value="in" <?= $v['list_mode'] !== 'out' ? 'selected' : '' ?>>In list</option>
					<option value="out" <?= $v['list_mode'] === 'out' ? 'selected' : '' ?>>Not in list</option>
				</select>
				<select name="list">
					<option value="">Any list</option>
					<?php foreach ($pickers as $name => $count): ?>
						<option value="<?= View::e($name) ?>" <?= $v['list'] === $name ? 'selected' : '' ?>><?= View::e(Lists::label($name)) ?></option>
					<?php endforeach ?>
				</select>
				<button>Filter</button>
			</div>
		</details>
	</form>
	<form method="post">
		<fieldset role="group">
			<input name="name" list="list-names" pattern="[\w.\-]+" placeholder="List name" required>
			<datalist id="list-names"><?php foreach ($lists as $name => $count): ?><option value="<?= View::e($name) ?>"><?php endforeach ?></datalist>
			<button name="action" value="replace" data-tooltip="The list becomes these <?= $total ?> sets">Replace</button>
			<button name="action" value="add" data-tooltip="Adds these <?= $total ?> sets to the list, creating it">Add to</button>
			<button name="action" value="remove" data-tooltip="Removes these <?= $total ?> sets from the list">Remove from</button>
			<button name="action" value="deploy" class="secondary" formnovalidate data-tooltip="Add them to the Deploy list">Add to Deploy</button>
		</fieldset>
	</form>
	<?php if ($profiled): ?>
		<form method="post" class="inline">
			<label data-tooltip="The next run searches them afresh instead of trying their old counter first. A bad parent row, or a bad row in Hints from, can still bring it back"><input type="checkbox" required> Forget the profiler and playing results of these <?= $profiled ?> sets</label>
			<button name="action" value="forget" class="secondary outline" <?= $busy ? 'disabled data-tooltip="A profiler run is writing the results"' : '' ?>>Forget <?= $profiled ?> results</button>
		</form>
	<?php endif ?>
	<div class="table-bar">
		<p class="inline"><?= $total ?> sets.
			<?php if ($table): ?><a href="/pack?what=results" role="button" class="secondary" data-tooltip="results.tsv and credits.dat of <?= View::e($folder) ?>">Pack</a><?php endif ?></p>
	</div>
	<?php // Columns shown until the Columns menu says otherwise. ?>
	<?php $shown = ['status', 'reason', 'method', 'driver_status', 'coins_per_credit', 'profile', 'start_field', 'start_cost', 'freeplay', 'verified', 'game', 'year', 'manufacturer'] ?>
	<div class="overflow-auto">
		<table class="striped" data-columns="results">
			<thead><tr><?php foreach ($columns as $column): ?>
				<?= View::heading($column, $column, $column === 'set' ? '' : 'data-column="' . $column . '"' . (in_array($column, $shown, true) ? '' : ' data-hidden')) ?>
			<?php endforeach ?></tr></thead>
			<tbody>
				<?php foreach ($rows as $set => $row): ?>
					<tr>
						<td><a href="<?= View::e(View::set((string) $set)) ?>"><?= View::e((string) $set) ?></a><?php if (isset($titles[$set])): ?><br><small><?= View::e($titles[$set]) ?></small><?php endif ?></td>
						<?php foreach (array_slice($columns, 1) as $column): ?><td><?= View::e($row[$column]) ?></td><?php endforeach ?>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</div>
	<?= View::pager($total) ?>
<?php endif ?>
