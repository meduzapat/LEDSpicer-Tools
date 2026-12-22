<?php use LEDSpicerTools\Ui\Seeder, LEDSpicerTools\Ui\SeedingGuide, LEDSpicerTools\Ui\View; ?>
<?php if ($version === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<?php
	// The tab's state, carried by every form.
	$hidden = '<input type="hidden" name="tab" value="' . $tab . '">' . ($tab === 'queue' && $running
		? '<input type="hidden" name="source" value="' . View::e($source) . '">' . ($all ? '<input type="hidden" name="all" value="1">' : '')
		: '');
	$seeded = $set !== null && $seeder->seeded((string) $set);
	?>
	<p>Sets the profiler cannot fully prepare itself get their discovery seed here: a set's NVRAM, and its CFG when kept,
		saved right after a setup by hand (first boot, most players, 1 coin / 1 credit), with no coins. Every profiler run
		starts that set from a copy of it. MAME opens on this computer's display.</p>
	<div class="tabs">
		<a href="/seeds?tab=queue" role="button" class="<?= $tab === 'queue' ? '' : 'secondary outline' ?>">Queue</a>
		<a href="/seeds?tab=set" role="button" class="<?= $tab === 'set' ? '' : 'secondary outline' ?>">Single set</a>
	</div>
	<?php if ($tab === 'queue'): ?>
		<?php if (!$running): ?>
			<form method="get">
				<input type="hidden" name="tab" value="queue">
				<label>Queue
					<select name="source">
						<?php foreach ($queues as $result => $label): ?>
							<option value="<?= $result ?>"><?= $label ?> (<?= $result ?>)</option>
						<?php endforeach ?>
						<?php foreach ($lists as $name): ?>
							<option value="<?= View::e($name) ?>">List <?= View::e($name) ?></option>
						<?php endforeach ?>
					</select>
				</label>
				<label data-tooltip="Sets already seeded or reviewed come back, e.g. to keep a CFG they lack"><input type="checkbox" name="all" value="1"> Include sets with an outcome</label>
				<button>Start</button>
			</form>
		<?php else: ?>
			<form method="post" class="inline">
				<?= $hidden ?>
				<p><?= View::e($queues[$source] ?? "List $source") ?>: <?= count($queue) ?> sets<?= $all ? '' : ' without an outcome' ?>.
					<button name="action" value="abort" class="danger" data-tooltip="End the queue: outcomes given stay saved<?= $active !== null ? '; MAME stops and this recording is dropped' : '' ?>">Abort queue</button></p>
			</form>
		<?php endif ?>
	<?php else: ?>
		<form method="get">
			<input type="hidden" name="tab" value="set">
			<fieldset role="group" <?= $active !== null ? 'disabled' : '' ?>>
				<input name="set" pattern="\w+" value="<?= View::e((string) ($set ?? '')) ?>" placeholder="Any set, e.g. to change its DIP switches and profile it again" aria-label="Set" required>
				<button class="secondary">Show</button>
			</fieldset>
		</form>
	<?php endif ?>
	<?php if ($set !== null): ?>
		<?php $session = $seeder->session($set) ?>
		<article>
			<header><strong><?= View::e($set) ?></strong><?= isset($titles[$set]) ? ': ' . View::e($titles[$set]) : '' ?> <a href="<?= View::e(View::set($set)) ?>">overview</a></header>
			<?php $notes = $guide($set) ?>
			<?php if ($notes): ?>
				<ul><?php foreach ($notes as [$kind, $text]): ?><li <?= $kind === 'must' ? 'class="problem"' : '' ?>><strong><?= $kind ?></strong> <?= View::e($text) ?></li><?php endforeach ?></ul>
			<?php endif ?>
			<?php if ($session === null): ?>
				<form method="post" class="inline">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<p><strong>Seed:</strong> <?= $seeded ? 'saved' . ($seeder->seeds()[$set]['cfg'] ? ', with CFG' : '') : 'none' ?></p>
					<?php if ($seeded): ?>
						<button name="action" value="open_seed" data-tooltip="Open MAME from a copy of the seed, to change its settings">Edit seed</button>
					<?php endif ?>
					<button name="action" value="open" class="<?= $seeded ? 'secondary' : '' ?>" data-tooltip="Open MAME from empty NVRAM, as a first boot">Create seed</button>
					<?php if ($seeded): ?>
						<button name="action" value="delete" class="danger" data-tooltip="Delete the seed's NVRAM and CFG: the profiler boots the set empty">Delete seed</button>
						<?php if ($seeder->seeds()[$set]['cfg']): ?>
							<button name="action" value="delete_cfg" class="danger outline" data-tooltip="Delete the CFG alone: the NVRAM stays, DIPs go back to their defaults">Delete CFG</button>
						<?php endif ?>
					<?php endif ?>
					<?php if ($tab === 'queue'): ?>
						<button name="action" value="skip" class="secondary">Skip</button>
					<?php endif ?>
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
					<button name="action" value="good" <?= $session['nvram'] || $session['cfg'] ? '' : 'disabled' ?> data-tooltip="Save this recording as the set's seed">Save seed</button>
					<button name="action" value="test" class="secondary" <?= $session['nvram'] ? '' : 'disabled' ?> data-tooltip="Play the recording in a throwaway copy">Test</button>
					<button name="action" value="<?= $session['from'] === 'seed' ? 'open_seed' : 'open' ?>" class="secondary" data-tooltip="Discard this recording and start again <?= $session['from'] === 'seed' ? 'from the seed' : 'from empty NVRAM' ?>">Rerun</button>
					<button name="action" value="skip" class="secondary" data-tooltip="Discard this recording<?= $tab === 'queue' ? '; the set comes back next time' : '' ?>"><?= $tab === 'queue' ? 'Skip' : 'Discard' ?></button>
				</form>
				<p><small>Save seed keeps this recording as the seed. Test plays it in a throwaway copy to check the setup holds; the
					recording stays as it is. Rerun starts over the same way this session started. <?= $tab === 'queue' ? 'Skip decides later: the set shows up again next time.' : 'Discard drops the recording; the seed stays as it was.' ?></small></p>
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
					<td><a href="<?= View::e(View::set((string) $name)) ?>"><?= View::e($name) ?></a><?php if (isset($titles[$name])): ?><br><small><?= View::e($titles[$name]) ?></small><?php endif ?></td>
					<td class="number"><?= $seed['nvram'] ?? '-' ?></td>
					<td><?= $seed['cfg'] ? 'yes' : '' ?></td>
					<td><?= date('Y-m-d H:i', $seed['date']) ?></td>
					<td>
						<form method="post" class="inline">
							<input type="hidden" name="tab" value="set"><input type="hidden" name="set" value="<?= View::e($name) ?>">
							<?php if ($active === null): ?>
								<a href="/seeds?<?= View::e(http_build_query(['tab' => 'set', 'set' => $name])) ?>" role="button" class="secondary">Edit</a>
							<?php endif ?>
							<button name="action" value="profile" class="secondary" <?= $busy ? 'disabled' : '' ?>>Profile now</button>
							<button name="action" value="delete" class="danger outline" <?= $active !== null ? 'disabled' : '' ?>>Delete seed</button>
						</form>
					</td>
				</tr>
			<?php endforeach ?>
		</tbody>
	</table>
<?php endif ?>
