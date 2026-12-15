<?php use LEDSpicerTools\Ui\Seeder, LEDSpicerTools\Ui\View; ?>
<?php if (!$versions): ?>
	<p><a href="/versions">Add a MAME version</a> first.</p>
<?php else: ?>
	<?php $hidden = '<input type="hidden" name="version" value="' . View::e($version) . '"><input type="hidden" name="source" value="' . View::e($source) . '">' ?>
	<p>A seed is a set's NVRAM, and its CFG when kept, saved right after its first-boot setup by hand, with no coins.
		Every profiler run starts that set from a copy of it. MAME opens on this computer's display.</p>
	<form method="get">
		<fieldset <?= $active !== null ? 'disabled' : '' ?>><div class="grid">
			<label>MAME version
				<select name="version">
					<?php foreach ($versions as $folder): ?>
						<option <?= $folder === $version ? 'selected' : '' ?>><?= View::e($folder) ?></option>
					<?php endforeach ?>
				</select>
			</label>
			<label>Queue
				<select name="source">
					<option value="">Results found:needs_setup</option>
					<?php foreach ($lists as $name): ?>
						<option value="<?= View::e($name) ?>" <?= $name === $source ? 'selected' : '' ?>>List <?= View::e($name) ?></option>
					<?php endforeach ?>
				</select>
			</label>
		</div>
		<button class="secondary">Show</button></fieldset>
	</form>
	<p><?= count($queue) ?> sets without an outcome.</p>
	<?php if ($set !== null): ?>
		<?php $session = $seeder->session($set) ?>
		<article>
			<header><strong><?= View::e($set) ?></strong><?= isset($titles[$set]) ? ': ' . View::e($titles[$set]) : '' ?><?php if ($source === '' && in_array($set, $queue, true)): ?> <a href="/set?version=<?= urlencode($version) ?>&set=<?= urlencode($set) ?>">result</a><?php endif ?></header>
			<?php if ($session === null): ?>
				<form method="post" class="inline">
					<?= $hidden ?><input type="hidden" name="set" value="<?= View::e($set) ?>">
					<button name="action" value="open">Open in MAME</button>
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
					<label><input type="checkbox" name="cfg" <?= $session['cfg'] ? '' : 'disabled' ?>> Keep CFG (DIP switches or jumpers changed)</label>
					<button name="action" value="good" <?= $session['nvram'] || $session['cfg'] ? '' : 'disabled' ?> data-tooltip="Save this recording as the set's seed">Good</button>
					<button name="action" value="test" class="secondary" <?= $session['nvram'] ? '' : 'disabled' ?> data-tooltip="Play the recording in a throwaway copy">Test</button>
					<button name="action" value="open" class="secondary" data-tooltip="Discard this recording and set the game up again">Rerun</button>
					<button name="action" value="skip" class="secondary" data-tooltip="Discard this recording; the set comes back next time">Skip</button>
				</form>
				<p><small>Good saves this recording as the seed. Test plays it in a throwaway copy to check the setup holds; the
					recording stays as it is. Rerun starts over from empty NVRAM. Skip decides later: the set shows up again next time.</small></p>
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
		</article>
	<?php endif ?>
	<h2>Seeds</h2>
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
								<a href="/seeds?<?= View::e(http_build_query(['version' => $version, 'source' => $source, 'set' => $name])) ?>" role="button" class="secondary">Re-seed</a>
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
