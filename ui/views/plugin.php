<?php use LEDSpicerTools\Ui\PluginTest, LEDSpicerTools\Ui\View; ?>
<?php if (!$versions): ?>
	<p><a href="/versions">Add a MAME version</a> first.</p>
<?php elseif ($active === null): ?>
	<p>Plays a set in a MAME window with the coinop plugin, from a fresh copy of its seed, and checks what the plugin
		reports. MAME opens on this computer's display.</p>
	<form method="get">
		<label>MAME version
			<select name="version" data-submit>
				<?php foreach ($versions as $folder): ?>
					<option <?= $folder === $version ? 'selected' : '' ?>><?= View::e($folder) ?></option>
				<?php endforeach ?>
			</select>
		</label>
	</form>
	<?php foreach ($problems as [$message, $link, $blocking]): ?>
		<p class="<?= $blocking ? 'problem' : 'warning' ?>"><?= View::e($message) ?>. <a href="<?= $link ?>">Fix it →</a></p>
	<?php endforeach ?>
	<?php if (!array_filter(array_column($problems, 2))): ?>
		<form method="post" class="grid launch">
			<input type="hidden" name="version" value="<?= View::e($version) ?>">
			<input name="set" value="<?= View::e($set) ?>" list="sets" autocomplete="off" required aria-label="Set"
				placeholder="Search <?= count($sets) ?> sets in credits.dat by set or title">
			<datalist id="sets"><?php foreach ($sets as $option): ?><option value="<?= View::e($option) ?>"><?php endforeach ?></datalist>
			<button name="action" value="launch">Launch</button>
		</form>
	<?php endif ?>
	<?php $results = $test->results($version) ?>
	<?php if ($results): ?>
		<h2>Tested on <?= View::e($version) ?></h2>
		<table>
			<thead><tr><th>Set</th><th>Result</th><th>Failed</th><th>Issues</th><th>Date</th></tr></thead>
			<tbody>
				<?php foreach ($results as $row): ?>
					<tr><td><?= View::e($row['set']) ?></td><td><?= $row['result'] ?></td><td><?= View::e($row['failed']) ?></td><td><?= View::e($row['issues']) ?></td><td><?= $row['date'] ?></td></tr>
				<?php endforeach ?>
			</tbody>
		</table>
	<?php endif ?>
<?php else: ?>
	<?php $state = $test->state() ?>
	<?php $hidden = '<input type="hidden" name="version" value="' . View::e($version) . '"><input type="hidden" name="set" value="' . View::e($set) . '">' ?>
	<h2><?= View::e($set) ?> <small>(<?= View::e($version) ?>, profile <?= View::e($active['profile']) ?>)</small></h2>
	<form method="post" class="inline">
		<?= $hidden ?>
		<?php if ($active['open']): ?>
			<span aria-busy="true">MAME is running.</span> <button name="action" value="stop" class="secondary">Stop MAME</button>
		<?php else: ?>
			MAME has quit. <button name="action" value="launch" class="secondary">Launch again</button>
		<?php endif ?>
	</form>
	<div class="grid">
		<article>
			<header><strong>Plugin</strong></header>
			<div id="live" data-open="<?= $active['open'] ? 1 : 0 ?>"><?php require __DIR__ . '/plugin-live.php' ?></div>
			<?php if (!$active['open'] && trim($state['log']) !== ''): ?>
				<small>MAME's output</small><pre><?= View::e(View::tail($state['log'])) ?></pre>
			<?php endif ?>
		</article>
		<article>
			<header><strong>Checklist</strong></header>
			<form method="post">
				<?= $hidden ?>
				<table>
					<tbody>
						<?php foreach ($state['rows'] as $key => [$label, $hint, $seen]): ?>
							<tr data-row="<?= $key ?>">
								<td class="seen"><?= $seen ? '✓' : '○' ?></td>
								<td><?= View::e($label) ?><br><small><?= View::e($hint) ?></small></td>
								<td><select name="marks[<?= $key ?>]">
									<?php foreach (PluginTest::MARKS as $mark): ?>
										<option value="<?= $mark ?>" <?= $seen && $mark === 'pass' ? 'selected' : '' ?>><?= $mark === '' ? 'open' : $mark ?></option>
									<?php endforeach ?>
								</select></td>
							</tr>
						<?php endforeach ?>
					</tbody>
				</table>
				<?php if (!$state['rows']): ?><p>The checklist comes with the plugin's header.</p><?php endif ?>
				<label>Issues to investigate <textarea name="issues" rows="2"></textarea></label>
				<div class="inline">
					<button name="action" value="save" <?= $active['open'] ? 'disabled data-tooltip="Quit MAME first"' : '' ?>>Save</button>
					<button name="action" value="skip" class="secondary" <?= $active['open'] ? 'disabled' : '' ?>>Skip</button>
					<span id="open-rows" class="problem"></span>
				</div>
				<small>Saved as pass when every row is pass or n/a, as fail when any row failed; to tests/<?= View::e($version) ?>.tsv.</small>
			</form>
		</article>
	</div>
<?php endif ?>
