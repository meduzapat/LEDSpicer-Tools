<?php use LEDSpicerTools\Ui\Lists, LEDSpicerTools\Ui\View; ?>
<?php if ($machines === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<?php
	$hidden = '<input type="hidden" name="filter" value="' . View::e($filter) . '"><input type="hidden" name="search" value="' . View::e($search) . '">';
	?>
	<p>The Deployment profile: how each set's cabinet is set up, its factory shape and what you changed. Publish writes
		it into gameData. MAME's own nvram and cfg are the set's Deployment files: start them from the Discovery files,
		and Save sets the DIP switches in MAME's cfg.</p>
	<?php if ($undeployed): ?>
		<form method="post" id="undeployed" class="inline"><?= $hidden ?>
			<p class="warning">Seeded sets without Deployment files, which Plugin test and Deploy boot blank: <?= $undeployed ?>.
				<button name="action" value="starts" data-busy="Copying…" data-tooltip="Copies their Discovery files into MAME's own nvram and cfg, then sets the DIPs; sets MAME has files for stay">Start them from Discovery</button></p>
		</form>
	<?php endif ?>
	<?php if ($set !== null): ?>
		<?php $set = (string) $set ?>
		<article>
			<header><strong><?= View::e($set) ?></strong><?= isset($titles[$set]) ? ': ' . View::e($titles[$set]) : '' ?> <a href="<?= View::e(View::set($set)) ?>">overview</a></header>
			<?php [$shape, $factory] = [$machines->current($set), $machines->factory($set)] ?>
			<form method="post" data-choices="<?= View::e(json_encode(array_column($machines->choices($set), 'shape'))) ?>">
				<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
				<div class="grid">
					<?php foreach ($machines->fields($set) as $field => $values): ?>
						<label><?= $machines::FIELDS[$field] ?>
							<select name="shape[<?= $field ?>]">
								<?php foreach ($values as $value): ?>
									<option value="<?= View::e($value) ?>" <?= $value === ($shape[$field] ?? '') ? 'selected' : '' ?>><?= View::e(ucfirst($value) ?: 'Default') ?><?= $value === ($factory[$field] ?? '') ? ' (factory)' : '' ?></option>
								<?php endforeach ?>
							</select>
						</label>
					<?php endforeach ?>
					<?php if (!$machines->playersDip($set)): ?>
						<label data-tooltip="No DIP switch sets the players: set the same in the game's own menu, then Launch">Players
							<select name="values[ps]">
								<?php for ($players = 1; $players <= $machines->players($set); $players++): ?>
									<option <?= (string) $players === $shape['ps'] ? 'selected' : '' ?>><?= $players ?></option>
								<?php endfor ?>
							</select>
						</label>
					<?php endif ?>
					<?php if ($machines->priced($set)): ?>
						<label data-tooltip="Free play only where the set offers it; a price its switches lack keeps the factory coinage">Price
							<select name="values[price]">
								<option value=""><?= View::e('Cabinet: ' . View::price($machines->pricing($set, $machines->coinage)[0])) ?></option>
								<?php foreach ([...$machines->free($set) ? ['free'] : [], ...$machines->offered($set)] as $price): ?>
									<option value="<?= $price ?>" <?= $price === ($shape['price'] ?? null) ? 'selected' : '' ?>><?= View::e(ucfirst(View::price($price))) ?></option>
								<?php endforeach ?>
							</select>
						</label>
					<?php endif ?>
					<?php if (in_array($machines->factory($set)['pm'] ?? '', ['alt', 'shared'], true) && $shape['ps'] !== '1'): ?>
						<label data-tooltip="Players taking turns: one set of controls shared, or their own">Controllers
							<select name="values[pm]">
								<?php foreach ($machines::MODES as $mode => $label): ?>
									<option value="<?= $mode ?>" <?= $mode === $shape['pm'] ? 'selected' : '' ?>><?= $label ?></option>
								<?php endforeach ?>
							</select>
						</label>
					<?php endif ?>
				</div>
				<?php if (!$machines->playersDip($set)): ?>
					<p><small>Players are not set by a DIP switch: set the same number in the game's own menu, if it has one, with Launch.</small></p>
				<?php endif ?>
				<?php if (!$machines->priced($set)): ?>
					<p><small>The price is not set by a DIP switch: set or check it in the game's own menu, if it has one, with Launch.</small></p>
				<?php endif ?>
				<label data-tooltip="Without it, the set's clones take this too"><input type="checkbox" name="only"> This set only</label>
				<button name="action" value="save">Save</button>
				<button name="action" value="reset" class="secondary" data-tooltip="Remove this set's own lines">Reset to factory</button>
			</form>
			<p>Now: <?= View::e(View::shape($machines->current($set))) ?><?= $machines->priced($set) ? ', ' . View::e(View::price($machines->pricing($set)[0])) : '' ?>. Factory: <?= View::e(View::shape($machines->factory($set))) ?>.
				MAME's cfg: <?= View::e(View::shape($machines->inCfg($set))) ?>.</p>
			<?php if ($opened !== null && $opened['open']): ?>
				<p id="reload" aria-busy="true">MAME is open with <?= View::e($opened['set']) ?>. Press <kbd>Tab</kbd> for the DIP switches
					(or Machine Configuration), use the game's own menu for the rest, then quit with <kbd>Esc</kbd>.</p>
			<?php else: ?>
				<form method="post" class="inline">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<button name="action" value="start" class="secondary" data-tooltip="Copy the Discovery files into MAME's own nvram and cfg, then set the DIPs saved here">Start from Discovery</button>
					<label data-tooltip="MAME has its own files for this set: start them over"><input type="checkbox" name="replace" <?= $machines->deployed($set) ? 'required' : '' ?>> Replace what MAME has</label>
					<button name="action" value="open" formnovalidate class="secondary" data-tooltip="MAME with the Deployment files: what you change stays, and this run tests nothing">Launch</button>
					<button name="action" value="test" formnovalidate class="secondary" data-tooltip="MAME with a throwaway copy of the Deployment files">Test</button>
					<?php if (in_array($set, $machines->old(), true)): ?>
						<button name="action" value="restore" formnovalidate class="secondary" data-tooltip="Copy this set's nvram and cfg back from the backup, over what MAME has">Restore from backup</button>
					<?php endif ?>
					<?php if ($machines->inCfg($set) != $machines->current($set)): ?>
						<button name="action" value="use" formnovalidate data-tooltip="Save the shape MAME's cfg has">Use MAME's settings</button>
					<?php endif ?>
				</form>
			<?php endif ?>
		</article>
	<?php endif ?>
	<form method="get">
		<div class="grid">
			<select name="filter" onchange="this.form.submit()">
				<?php foreach (['' => 'Every set with a shape or price to choose', 'factory' => 'Differs from factory', 'cfg' => "Differs from MAME's cfg", 'unmapped' => 'Has settings the shape map lacks'] as $value => $label): ?>
					<option value="<?= $value ?>" <?= $value === $filter ? 'selected' : '' ?>><?= $label ?></option>
				<?php endforeach ?>
			</select>
			<input type="search" name="search" value="<?= View::e($search) ?>" data-sets="all" placeholder="Set or title">
		</div>
	</form>
	<p class="inline"><?= $total ?> sets in <?= $groups ?> families.
		<?php if ($filter === 'cfg' && $total): ?>
			<form method="post" class="inline"><?= $hidden ?><button name="action" value="all" class="secondary" data-tooltip="Every set takes the shape its MAME cfg has">Use MAME's settings for all</button>
				<button name="action" value="write" data-tooltip="Every set's MAME cfg takes its shape and price: after changing the cabinet in Settings">Write to MAME's cfg for all</button></form>
		<?php endif ?></p>
	<div class="overflow-auto">
		<table class="striped">
			<thead><tr><?= View::heading('set', 'Set') ?><th>Now</th><th>Factory</th><th>MAME's cfg</th><?= $filter === 'unmapped' ? '<th>Not in the map</th>' : '' ?></tr></thead>
			<tbody>
				<?php foreach ($families as $members): ?>
					<?php [$row, $clones] = [array_shift($members), $members] ?>
					<?php [$current, $factory, $cfg] = [$machines->current($row), $machines->factory($row), $machines->inCfg($row)] ?>
					<tr>
						<td><a href="<?= View::e($back) ?>&amp;set=<?= urlencode($row) ?>"><?= View::e($row) ?></a><?php if (isset($titles[$row])): ?><br><small><?= View::e($titles[$row]) ?></small><?php endif ?>
							<?php if ($clones): ?>
								<?php $own = array_filter($clones, $machines->own(...)) ?>
								<details>
									<summary><?= count($clones) ?> clone<?= count($clones) === 1 ? '' : 's' ?><?= $own ? ', ' . count($own) . ' with their own' : '' ?></summary>
									<small>Clones take the family's choices unless they have their own.</small><br>
									<?php foreach ($clones as $clone): ?>
										<a href="<?= View::e($back) ?>&amp;set=<?= urlencode($clone) ?>"><?= View::e($clone) ?></a>
										<small><?= $machines->own($clone) ? 'own: ' . View::e(View::shape($machines->current($clone))) : 'inherits' ?><?= $machines->differs($clone) ? ", MAME's cfg differs" : '' ?></small><br>
									<?php endforeach ?>
								</details>
							<?php endif ?></td>
						<td <?= $current != $factory ? 'class="changed"' : '' ?>><?= View::e(View::shape($current)) ?><?= $machines->priced($row) ? '<br><small>' . View::e(View::price($machines->pricing($row)[0])) . '</small>' : '' ?></td>
						<td><?= View::e(View::shape($factory)) ?></td>
						<td <?= $machines->differs($row) ? 'class="changed"' : '' ?>><?= View::e($machines->differs($row) ? View::shape($cfg) : 'same') ?></td>
						<?php if ($filter === 'unmapped'): ?><td><?= View::e(implode('; ', $machines->unmapped($row))) ?></td><?php endif ?>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
	</div>
	<?= View::pager($groups) ?>
	<h2 id="deployment">Deployment files</h2>
	<?php $old = $machines->cleaned() ?>
	<?php if ($old !== null): ?>
		<form method="post"><?= $hidden ?>
			<fieldset role="group">
				<select name="list" aria-label="Sets">
					<option value="">Every set in the backup</option>
					<?php foreach ($lists as $name): ?><option value="<?= View::e($name) ?>"><?= View::e(Lists::label($name)) ?></option><?php endforeach ?>
				</select>
				<button name="action" value="restores" class="secondary" data-busy="Copying…" data-tooltip="Copies their nvram and cfg back from the backup, over what MAME has">Restore from backup</button>
			</fieldset>
			<small>Backup of <?= date('Y-m-d H:i', $old) ?>, in <code>nvram_old</code> and <code>cfg_old</code>.</small>
		</form>
	<?php endif ?>
	<form method="post"><?= $hidden ?>
		<fieldset role="group">
			<input name="confirm" pattern="DELETE" required placeholder="Type DELETE" aria-label="Confirmation">
			<button name="action" value="clean" class="danger" data-tooltip="MAME's default.cfg, its global settings, stays">Clean Deployment files</button>
		</fieldset>
		<small>Moves MAME's own nvram and per-set cfg to a backup (<code>nvram_old</code>, <code>cfg_old</code>); Machines choices stay and go back in with Start from Discovery.
			<?= $old === null ? '' : '<strong>Replaces the backup of ' . date('Y-m-d H:i', $old) . '.</strong>' ?></small>
	</form>
<?php endif ?>
