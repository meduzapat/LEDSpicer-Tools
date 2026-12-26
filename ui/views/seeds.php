<?php use LEDSpicerTools\Ui\Lists, LEDSpicerTools\Ui\Seeder, LEDSpicerTools\Ui\SeedingGuide, LEDSpicerTools\Ui\View; ?>
<?php if ($version === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<?php
	// The tab's state, carried by every form.
	$hidden = '<input type="hidden" name="tab" value="' . $tab . '">' . ($tab === 'queue' && $running
		? '<input type="hidden" name="source" value="' . View::e($source) . '">' . ($all ? '<input type="hidden" name="all" value="1">' : '')
		: '');
	$seeded = $set !== null && $seeder->seeded((string) $set);
	// What the set keeps: NVRAM (its own memory) or only the DIP settings in its CFG; unknown while MAME fails on it.
	$what   = $nvram === false ? 'CFG' : 'NVRAM';
	?>
	<p>Sets the profiler cannot fully prepare itself are set up here by hand (first boot, most players, 1 coin /
		1 credit), with no coins: their NVRAM, and the DIP switches and machine configuration in their CFG, are saved for
		Discovery. Every profiler run starts that set from a copy of them. Machines without NVRAM keep their settings in
		DIP switches alone. MAME opens on this computer's display.</p>
	<?php require __DIR__ . '/outdated.php' ?>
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
							<option value="<?= View::e($name) ?>"><?= View::e(Lists::label($name)) ?></option>
						<?php endforeach ?>
					</select>
				</label>
				<label data-tooltip="Sets already saved or reviewed come back, e.g. to change their settings"><input type="checkbox" name="all" value="1"> Include sets with an outcome</label>
				<button data-busy="Finding the first set…">Start</button>
			</form>
		<?php else: ?>
			<form method="post" class="inline">
				<?= $hidden ?>
				<p><?= View::e($queues[$source] ?? "List $source") ?>: <?= count($queue) ?> sets<?= $all ? '' : ' without an outcome' ?>.
					<?php if ($passed): ?><small data-tooltip="<?= View::e(implode(', ', $passed)) ?>">Passed over <?= count($passed) ?> without NVRAM: the profiler sets their DIPs.</small><?php endif ?>
					<button name="action" value="abort" class="danger" data-tooltip="End the queue: outcomes given stay saved<?= $active !== null ? '; MAME stops and this recording is dropped' : '' ?>">Abort queue</button></p>
			</form>
		<?php endif ?>
	<?php else: ?>
		<form method="get">
			<input type="hidden" name="tab" value="set">
			<fieldset role="group" <?= $active !== null ? 'disabled' : '' ?>>
				<input name="set" pattern="\w+" value="<?= View::e((string) ($set ?? '')) ?>" data-sets="all" placeholder="Any set, e.g. to change its DIP switches and profile it again" aria-label="Set" required>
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
			<?php if (is_string($nvram)): ?>
				<p class="problem">MAME fails on this set, so whether it keeps NVRAM is unknown:</p>
				<pre><?= View::e($nvram) ?></pre>
			<?php endif ?>
			<?php if ($session === null): ?>
				<?php $saved = $seeded ? $seeder->seeds()[$set] : null ?>
				<form method="post" class="inline">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<p><strong>Saved:</strong> <?= $saved === null ? 'nothing' : implode(' and ', array_keys(array_filter(['NVRAM' => $saved['nvram'] !== null, 'DIP settings' => $saved['cfg']]))) ?>
						<?php if (count($group) > 1): ?><br><small data-tooltip="Same family and hardware: a set without a seed of its own takes the first one here">Seed group: <?= implode(', ', array_map(fn(string $member): string => '<a href="/seeds?tab=set&set=' . View::e($member) . '">' . View::e($member) . '</a>' . ($seeder->seeded($member) ? ' (seeded)' : ''), $group)) ?></small><?php endif ?>
						<?php if ($source !== null && !$seeded): ?><br><span data-tooltip="Same family and hardware: it starts from that seed until it has its own. Edit saves one of its own">Inherits the seed of <a href="/seeds?tab=set&set=<?= View::e($source) ?>"><?= View::e($source) ?></a></span><?php endif ?></p>
					<?php if ($source !== null): ?>
						<button name="action" value="open_seed" data-tooltip="Open MAME from a copy of <?= $seeded ? 'what is saved' : "$source's seed" ?>, to change its settings">Edit <?= $what ?></button>
					<?php endif ?>
					<button name="action" value="open" class="<?= $source !== null ? 'secondary' : '' ?>" data-tooltip="<?= $what === 'CFG' ? 'Open MAME with factory DIP switches' : 'Open MAME from empty NVRAM, as a first boot' ?>">Create <?= $what ?></button>
					<?php if ($seeded): ?>
						<button name="action" value="delete" class="danger" data-tooltip="<?= $what === 'CFG' ? 'Delete the CFG: the profiler boots factory DIP switches' : 'Delete the NVRAM and CFG: the profiler boots the set empty' ?>">Delete <?= $what ?></button>
						<?php if ($what === 'NVRAM' && $saved['cfg']): ?>
							<button name="action" value="delete_cfg" class="danger outline" data-tooltip="Delete the CFG alone: the NVRAM stays, DIPs go back to their defaults">Delete CFG</button>
						<?php endif ?>
					<?php endif ?>
					<?php if ($tab === 'queue'): ?>
						<button <?= $tab === 'queue' ? 'data-busy="Finding the next set…"' : '' ?> name="action" value="skip" class="secondary">Skip</button>
					<?php endif ?>
				</form>
			<?php elseif ($session['open']): ?>
				<p id="reload" aria-busy="true">Waiting for MAME results.</p>
				<?php if ($what === 'CFG'): ?>
					<p>Set the DIP switches and machine configuration in MAME's menu (<kbd>Tab</kbd>). Insert no coins. Quit with <kbd>Esc</kbd>.</p>
				<?php else: ?>
					<p>Set the game up. Press <kbd>Shift</kbd>+<kbd>F3</kbd> (hard reset, like a power cycle): it should not ask for
						setup again when the game starts. Insert no coins. Quit with <kbd>Esc</kbd>.</p>
				<?php endif ?>
			<?php elseif ($session['testing']): ?>
				<p id="reload" aria-busy="true">Testing the recording: MAME plays a throwaway copy. Quit MAME to come back here.</p>
			<?php else: ?>
				<p>
					<?php if ($what === 'NVRAM'): ?>
						NVRAM: <?= $session['nvram'] ? implode(', ', array_map(fn(string $file, int $size): string => View::e($file) . " ($size bytes)", array_keys($session['nvram']), $session['nvram'])) : 'none written' ?>.
					<?php endif ?>
					DIP settings differing from the factory ones: <?= $session['settings'] ?>.
					<?= $session['exit'] ? "MAME quit with error {$session['exit']}." : '' ?>
				</p>
				<?php if (trim($session['log']) !== ''): ?>
					<pre><?= View::e($session['log']) ?></pre>
				<?php endif ?>
				<form method="post" class="inline">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<?php $recorded = $session['nvram'] || $session['settings'] ?>
					<button name="action" value="good" <?= $tab === 'queue' ? 'data-busy="Finding the next set…"' : '' ?> <?= $recorded ? '' : 'disabled' ?> data-tooltip="Save this recording for Discovery: the NVRAM and the DIP settings, never key maps or counters">Save <?= $what ?></button>
					<button name="action" value="test" class="secondary" <?= $recorded ? '' : 'disabled' ?> data-tooltip="Play the recording in a throwaway copy">Test</button>
					<button name="action" value="<?= $session['from'] === 'seed' ? 'open_seed' : 'open' ?>" class="secondary" data-tooltip="Discard this recording and start again <?= $session['from'] === 'seed' ? 'from what is saved' : ($what === 'CFG' ? 'from factory DIP switches' : 'from empty NVRAM') ?>">Rerun</button>
					<button name="action" value="skip" class="secondary" <?= $tab === 'queue' ? 'data-busy="Finding the next set…"' : '' ?> data-tooltip="Discard this recording<?= $tab === 'queue' ? '; the set comes back next time' : '' ?>"><?= $tab === 'queue' ? 'Skip' : 'Discard' ?></button>
				</form>
				<p><small>Save <?= $what ?> keeps this recording for Discovery. Test plays it in a throwaway copy to check the setup holds; the
					recording stays as it is. Rerun starts over the same way this session started. <?= $tab === 'queue' ? 'Skip decides later: the set shows up again next time.' : 'Discard drops the recording; what is saved stays as it was.' ?></small></p>
			<?php endif ?>
			<?php if (!$session || !$session['open'] && !$session['testing']): ?>
				<form method="post">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<fieldset role="group">
						<input name="note" placeholder="Note (optional)">
						<select name="cause">
							<?php foreach (Seeder::CAUSES as $cause): ?><option><?= $cause ?></option><?php endforeach ?>
						</select>
						<button <?= $tab === 'queue' ? 'data-busy="Finding the next set…"' : '' ?> name="action" value="ignore" class="secondary">Ignore</button>
						<button <?= $tab === 'queue' ? 'data-busy="Finding the next set…"' : '' ?> name="action" value="not_needed" class="secondary">Not needed</button>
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
	<h2>Saved for Discovery <a href="/pack?what=seeds" role="button" class="secondary" data-tooltip="The review outcomes and the ignore list">Pack</a></h2>
	<table>
		<thead><tr><?= View::heading('set', 'Set') ?><th class="number">NVRAM bytes</th><?= View::heading('cfg', 'CFG') ?><?= View::heading('date', 'Saved') ?><th></th></tr></thead>
		<tbody>
			<?php $files = $seeder->seeds() ?>
			<?php foreach (View::page(View::sort($files)) as $name => $seed): ?>
				<tr>
					<td><a href="<?= View::e(View::set((string) $name)) ?>"><?= View::e($name) ?></a><?php if (isset($titles[$name])): ?><br><small><?= View::e($titles[$name]) ?></small><?php endif ?></td>
					<td class="number"><?= $seed['nvram'] ?? '-' ?></td>
					<td><?= $seed['cfg'] ? 'yes' : '' ?></td>
					<td class="fit"><?= date('Y-m-d H:i', $seed['date']) ?></td>
					<td class="fit">
						<form method="post" class="inline">
							<input type="hidden" name="tab" value="set"><input type="hidden" name="set" value="<?= View::e($name) ?>">
							<?php if ($active === null): ?>
								<a href="/seeds?<?= View::e(http_build_query(['tab' => 'set', 'set' => $name])) ?>" role="button" class="secondary">Edit</a>
							<?php endif ?>
							<button name="action" value="profile" class="secondary" <?= $busy ? 'disabled' : '' ?>>Profile now</button>
							<button name="action" value="delete" class="danger outline" <?= $active !== null ? 'disabled' : '' ?>>Delete</button>
						</form>
					</td>
				</tr>
			<?php endforeach ?>
		</tbody>
	</table>
	<?= View::pager(count($files)) ?>
	<?php $old = $seeder->cleaned() ?>
	<form method="post">
		<?= $hidden ?>
		<fieldset role="group">
			<input name="confirm" pattern="DELETE" required placeholder="Type DELETE" aria-label="Confirmation">
			<button name="action" value="clean" class="danger" <?= $active !== null ? 'disabled' : '' ?>>Clean Prepare files</button>
		</fieldset>
		<small>Moves every seed, recording and outcome to a backup (<code>seeds_old</code>): Prepare starts over.
			<?= $old === null ? '' : '<strong>Replaces the backup of ' . date('Y-m-d H:i', $old) . '.</strong>' ?></small>
	</form>
<?php endif ?>
