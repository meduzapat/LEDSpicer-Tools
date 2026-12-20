<?php use LEDSpicerTools\Ui\Seeder, LEDSpicerTools\Ui\SeedingGuide, LEDSpicerTools\Ui\View; ?>
<?php if ($version === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<?php $hidden = '<input type="hidden" name="source" value="' . View::e($source) . '">' . ($all ? '<input type="hidden" name="all" value="1">' : '') ?>
	<p>A seed is a set's NVRAM, and its CFG when kept, saved right after its first-boot setup by hand, with no coins.
		Every profiler run starts that set from a copy of it. MAME opens on this computer's display.</p>
	<form method="get">
		<fieldset <?= $active !== null ? 'disabled' : '' ?>><div class="grid">
			<label>Queue
				<select name="source">
					<option value="">Results found:needs_setup</option>
					<?php foreach ($lists as $name): ?>
						<option value="<?= View::e($name) ?>" <?= $name === $source ? 'selected' : '' ?>>List <?= View::e($name) ?></option>
					<?php endforeach ?>
				</select>
			</label>
		</div>
		<label data-tooltip="Sets already seeded or reviewed come back, e.g. to keep a CFG they lack"><input type="checkbox" name="all" value="1" <?= $all ? 'checked' : '' ?>> Include sets with an outcome</label>
		<button class="secondary">Show</button></fieldset>
	</form>
	<form method="get">
		<?= $hidden ?>
		<fieldset role="group" <?= $active !== null ? 'disabled' : '' ?>>
			<input name="set" pattern="\w+" placeholder="Any set, e.g. to change its DIP switches and profile it again" aria-label="Set" required>
			<button class="secondary">Show</button>
		</fieldset>
	</form>
	<p><?= count($queue) ?> sets<?= $all ? '' : ' without an outcome' ?>.</p>
	<?php if ($set !== null): ?>
		<?php $session = $seeder->session($set) ?>
		<article>
			<header><strong><?= View::e($set) ?></strong><?= isset($titles[$set]) ? ': ' . View::e($titles[$set]) : '' ?><?php if ($source === '' && in_array($set, $queue, true)): ?> <a href="/set?set=<?= urlencode($set) ?>">result</a><?php endif ?></header>
			<?php $notes = $guide($set) ?>
			<?php if ($notes): ?>
				<ul><?php foreach ($notes as [$kind, $text]): ?><li <?= $kind === 'must' ? 'class="problem"' : '' ?>><strong><?= $kind ?></strong> <?= View::e($text) ?></li><?php endforeach ?></ul>
			<?php endif ?>
			<?php if ($session === null): ?>
				<form method="post" class="inline">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<?php if ($seeder->seeded($set)): ?>
						<button name="action" value="open_seed" data-tooltip="Start from a copy of the set's seed, to change its settings">Open from seed</button>
						<button name="action" value="open" class="secondary" data-tooltip="Start from empty NVRAM, as a first boot">Open empty</button>
					<?php else: ?>
						<button name="action" value="open">Open in MAME</button>
					<?php endif ?>
					<button name="action" value="skip" class="secondary">Skip</button>
				</form>
			<?php elseif ($session['open']): ?>
				<p id="reload" aria-busy="true">Waiting for MAME results.</p>
				<p>Set the game up. Press <kbd>Shift</kbd>+<kbd>F3</kbd> (hard reset, like a power cycle): it should not ask for
					setup again when the game starts. Insert no coins. Quit with <kbd>Esc</kbd>.</p>
			<?php elseif ($session['testing']): ?>
				<p id="reload" aria-busy="true">Testing the recording: MAME plays a throwaway copy. Quit MAME to come back here.</p>
			<?php else: ?>
				<p>
					NVRAM: <?= $session['nvram'] ? implode(', ', array_map(fn(string $file, int $size): string => View::e($file) . " ($size bytes)", array_keys($session['nvram']), $session['nvram'])) : 'none written' ?>.
					CFG: <?= $session['cfg'] ? 'written' : 'none' ?>.
				</p>
				<?php if (trim($session['log']) !== ''): ?>
					<pre><?= View::e($session['log']) ?></pre>
				<?php endif ?>
				<form method="post" class="inline">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<label data-tooltip="MAME writes a CFG on every exit: DIP switches, jumpers, but also any key you remapped"><input type="checkbox" name="cfg" <?= $session['cfg'] ? 'checked' : 'disabled' ?>> Keep CFG</label>
					<button name="action" value="good" <?= $session['nvram'] || $session['cfg'] ? '' : 'disabled' ?> data-tooltip="Save this recording as the set's seed">Good</button>
					<button name="action" value="test" class="secondary" <?= $session['nvram'] ? '' : 'disabled' ?> data-tooltip="Play the recording in a throwaway copy">Test</button>
					<button name="action" value="<?= $session['from'] === 'seed' ? 'open_seed' : 'open' ?>" class="secondary" data-tooltip="Discard this recording and start again <?= $session['from'] === 'seed' ? 'from the seed' : 'from empty NVRAM' ?>">Rerun</button>
					<button name="action" value="skip" class="secondary" data-tooltip="Discard this recording; the set comes back next time">Skip</button>
				</form>
				<p><small>Good saves this recording as the seed. Test plays it in a throwaway copy to check the setup holds; the
					recording stays as it is. Rerun starts over the same way this session started. Skip decides later: the set shows up again next time.</small></p>
			<?php endif ?>
			<?php if (!$session || !$session['open'] && !$session['testing']): ?>
				<form method="post">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<fieldset role="group">
						<input name="note" placeholder="Note (optional)">
						<select name="cause">
							<?php foreach (Seeder::CAUSES as $cause): ?><option><?= $cause ?></option><?php endforeach ?>
						</select>
						<button name="action" value="ignore" class="secondary">Ignore</button>
						<button name="action" value="not_needed" class="secondary">Seed not needed</button>
					</fieldset>
				</form>
			<?php endif ?>
			<form method="post">
				<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
				<fieldset role="group">
					<input name="key" value="<?= View::e($set) ?>" pattern="=?[\w\/.]+" required aria-label="Set or driver" data-tooltip="A set (with its clones), =set (that set only) or a driver such as midway/midyunit.cpp">
					<select name="kind" aria-label="Kind"><?php foreach (SeedingGuide::KINDS as $kind): ?><option><?= $kind ?></option><?php endforeach ?></select>
					<input name="text" required placeholder="What to do or what you saw" aria-label="Note">
					<button name="action" value="guide" class="secondary">Add to guide</button>
				</fieldset>
			</form>
		</article>
	<?php endif ?>
	<h2>Seeds <a href="/pack?what=seeds" role="button" class="secondary" data-tooltip="The review outcomes and the ignore list">Pack</a></h2>
	<table>
		<thead><tr><th>Set</th><th class="number">NVRAM bytes</th><th>CFG</th><th>Saved</th><th></th></tr></thead>
		<tbody>
			<?php foreach ($seeder->seeds() as $name => $seed): ?>
				<tr>
					<td><?= View::e($name) ?><?php if (isset($titles[$name])): ?><br><small><?= View::e($titles[$name]) ?></small><?php endif ?></td>
					<td class="number"><?= $seed['nvram'] ?? '-' ?></td>
					<td><?= $seed['cfg'] ? 'yes' : '' ?></td>
					<td><?= date('Y-m-d H:i', $seed['date']) ?></td>
					<td>
						<form method="post" class="inline">
							<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($name) ?>">
							<?php if ($active === null): ?>
								<a href="/seeds?<?= View::e(http_build_query(['source' => $source, 'set' => $name])) ?>" role="button" class="secondary">Re-seed</a>
							<?php endif ?>
							<button name="action" value="profile" class="secondary" <?= $busy ? 'disabled' : '' ?>>Profile now</button>
							<button name="action" value="delete" class="secondary outline" <?= $active !== null ? 'disabled' : '' ?>>Delete</button>
						</form>
					</td>
				</tr>
			<?php endforeach ?>
		</tbody>
	</table>
<?php endif ?>
