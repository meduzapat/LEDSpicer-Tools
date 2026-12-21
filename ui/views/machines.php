<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($machines === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<?php
	// A shape as "cocktail, 2 players, 1 slot"; a value the DIPs leave out comes from -listxml.
	$describe = fn(array $shape): string => implode(', ', array_filter([
		$shape['layout'] ?? null,
		isset($shape['ps']) ? "$shape[ps] players" : null,
		isset($shape['cs']) ? "$shape[cs] slots" : null,
		isset($shape['panels']) ? "$shape[panels] panels" : null,
		isset($shape['pm']) ? "pm $shape[pm]" : null,
	])) ?: '-';
	$hidden = '<input type="hidden" name="filter" value="' . View::e($filter) . '"><input type="hidden" name="search" value="' . View::e($search) . '">';
	?>
	<p>How each set's cabinet is set up: its factory shape from the default DIP switches, and what you changed. Publish
		writes it into gameData. MAME's own settings are in its cfg; they are read, never written.</p>
	<?php if ($set !== null): ?>
		<?php $set = (string) $set ?>
		<article>
			<header><strong><?= View::e($set) ?></strong><?= isset($titles[$set]) ? ': ' . View::e($titles[$set]) : '' ?></header>
			<form method="post">
				<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
				<div class="grid">
					<?php $current = $machines->settings($set) ?>
					<?php foreach ($machines->sets[$set]['dips'] as $dip): ?>
						<label><?= View::e($dip->name) ?>
							<select name="settings[<?= View::e($dip->key()) ?>]">
								<?php foreach ($dip->settings as $value => $setting): ?>
									<?php $values = $machines->map->values($dip, $value) ?>
									<option value="<?= $value ?>" <?= $value === $current[$dip->key()] ? 'selected' : '' ?>><?= View::e($setting) ?><?= $value === $dip->default ? ' (factory)' : '' ?><?= $values ? '' : ': no effect' ?></option>
								<?php endforeach ?>
							</select>
						</label>
					<?php endforeach ?>
				</div>
				<label data-tooltip="Without it, the set's clones take this too"><input type="checkbox" name="only"> This set only</label>
				<button name="action" value="save">Save</button>
				<button name="action" value="reset" class="secondary" data-tooltip="Remove this set's own lines">Reset to factory</button>
			</form>
			<p>Now: <?= View::e($describe($machines->current($set))) ?>. Factory: <?= View::e($describe($machines->factory($set))) ?>.
				MAME's cfg: <?= View::e($describe($machines->inCfg($set))) ?>.</p>
			<?php if ($opened !== null && $opened['open']): ?>
				<p id="reload" aria-busy="true">MAME is open with <?= View::e($opened['set']) ?>. Press <kbd>Tab</kbd>, set the DIP switches
					(or Machine Configuration), then quit with <kbd>Esc</kbd>: MAME saves them to its cfg.</p>
			<?php else: ?>
				<form method="post" class="inline">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<button name="action" value="open" class="secondary" data-tooltip="Set the DIPs in MAME's own menu; its cfg keeps them">Open in MAME</button>
					<?php if ($machines->inCfg($set) != $machines->current($set)): ?>
						<button name="action" value="use" data-tooltip="Save the shape MAME's cfg has">Use MAME's settings</button>
					<?php endif ?>
				</form>
			<?php endif ?>
		</article>
	<?php endif ?>
	<form method="get">
		<div class="grid">
			<select name="filter" onchange="this.form.submit()">
				<?php foreach (['' => 'Every set with shape DIPs', 'factory' => 'Differs from factory', 'cfg' => "Differs from MAME's cfg", 'unmapped' => 'Has settings the shape map lacks'] as $value => $label): ?>
					<option value="<?= $value ?>" <?= $value === $filter ? 'selected' : '' ?>><?= $label ?></option>
				<?php endforeach ?>
			</select>
			<input type="search" name="search" value="<?= View::e($search) ?>" placeholder="Set or title">
		</div>
	</form>
	<p class="inline"><?= $total ?> sets<?= $total > count($sets) ? ', first ' . count($sets) . ' shown' : '' ?>.
		<?php if ($filter === 'cfg' && $total): ?>
			<form method="post" class="inline"><?= $hidden ?><button name="action" value="all" data-tooltip="Every set takes the shape its MAME cfg has">Use MAME's settings for all</button></form>
		<?php endif ?></p>
	<div class="overflow-auto">
		<table class="striped">
			<thead><tr><th>Set</th><th>Now</th><th>Factory</th><th>MAME's cfg</th><?= $filter === 'unmapped' ? '<th>Not in the map</th>' : '' ?></tr></thead>
			<tbody>
				<?php foreach ($sets as $row): ?>
					<?php [$current, $factory, $cfg] = [$machines->current($row), $machines->factory($row), $machines->inCfg($row)] ?>
					<tr>
						<td><a href="<?= View::e($back) ?>&amp;set=<?= urlencode($row) ?>"><?= View::e($row) ?></a><?php if (isset($titles[$row])): ?><br><small><?= View::e($titles[$row]) ?></small><?php endif ?></td>
						<td <?= $current != $factory ? 'class="changed"' : '' ?>><?= View::e($describe($current)) ?></td>
						<td><?= View::e($describe($factory)) ?></td>
						<td <?= $cfg != $current ? 'class="changed"' : '' ?>><?= View::e($cfg == $current ? 'same' : $describe($cfg)) ?></td>
						<?php if ($filter === 'unmapped'): ?><td><?= View::e(implode('; ', $machines->unmapped($row))) ?></td><?php endif ?>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</div>
<?php endif ?>
