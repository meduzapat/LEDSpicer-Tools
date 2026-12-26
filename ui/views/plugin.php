<?php use LEDSpicerTools\Ui\Lists, LEDSpicerTools\Ui\Pages, LEDSpicerTools\Ui\PluginTest, LEDSpicerTools\Ui\View; ?>
<?php if ($version === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php elseif ($active === null): ?>
	<p>Plays a set in a MAME window with the coinop plugin, from a fresh copy of its Deployment files, and checks what the plugin
		reports. MAME opens on this computer's display.</p>
	<?php require __DIR__ . '/behind.php' ?>
	<?php foreach ($problems as [$message, $link, $blocking]): ?>
		<p class="<?= $blocking ? 'problem' : 'warning' ?>"><?= View::e($message) ?>. <a href="<?= $link ?>">Fix it →</a></p>
	<?php endforeach ?>
	<?php $launchable = !array_filter(array_column($problems, 2)) ?>
	<?php if ($launchable): ?>
		<form method="post" class="grid launch">
			<input name="set" value="<?= View::e($set) ?>" data-sets="dat" required aria-label="Set" placeholder="Search credits.dat by set or title">
			<button name="action" value="launch">Launch</button>
		</form>
		<div class="grid">
			<article>
				<header><strong>Queue</strong></header>
				<form method="post">
					<select name="queue" aria-label="Queue">
						<?php foreach ($queues as $name => $count): ?>
							<option value="<?= View::e((string) $name) ?>" <?= $count === 0 ? 'disabled' : '' ?>><?= View::e((Pages::PLUGIN_QUEUES[$name] ?? Lists::label((string) $name)) . " ($count)") ?></option>
						<?php endforeach ?>
					</select>
					<button name="action" value="queue" data-busy="Opening the first set…">Start queue</button>
				</form>
				<small>Tests by hand, one set after another: Save or Skip opens the next.</small>
			</article>
			<article>
				<header><strong>Automatic run</strong></header>
				<form method="post">
					<select name="source" aria-label="Sets">
						<option value="">Every set in credits.dat (<?= $dat ?>)</option>
						<?php foreach ($lists as $name): ?>
							<option value="<?= View::e($name) ?>"><?= View::e(Lists::label($name)) ?></option>
						<?php endforeach ?>
					</select>
					<fieldset role="group">
						<input name="jobs" type="number" min="1" value="<?= View::e((string) $jobs) ?>" placeholder="Jobs (CPU count)" aria-label="Jobs" data-tooltip="MAME processes at once">
						<button name="action" value="auto" <?= $busy ? 'disabled data-tooltip="A run is in progress"' : '' ?>>Start run</button>
					</fieldset>
					<label data-tooltip="Without it, sets tested by hand or passed are kept and failed ones run again"><input type="checkbox" name="force"> Test again sets tested by hand or passed</label>
				</form>
				<small>The profiler plays every set without you and saves each result here, marked auto. Follow it on the Run page.</small>
			</article>
		</div>
	<?php endif ?>
	<?php $results = $test->results($version) ?>
	<?php if ($results): ?>
		<h2>Tested on <?= View::e($version) ?> <a href="/pack?what=plugin" role="button" class="secondary">Pack</a></h2>
		<table>
			<thead><tr><?= View::heading('set', 'Set') ?><?= View::heading('result', 'Result') ?><?= View::heading('date', 'Date') ?><th></th></tr></thead>
			<tbody>
				<?php foreach (View::page(View::sort($results)) as $row): ?>
					<tr><td><a href="<?= View::e(View::set($row['set'])) ?>"><?= View::e($row['set']) ?></a><?php if (isset($titles[$row['set']])): ?><br><small><?= View::e($titles[$row['set']]) ?></small><?php endif ?></td>
						<td class="<?= $row['result'] === 'pass' ? 'pass' : 'problem' ?>"><?= $row['result'] ?></td><td class="fit"><?= $row['date'] ?><?= $row['by'] === 'auto' ? ' <small>(auto)</small>' : '' ?></td>
						<td><details><summary role="button" class="secondary outline">Details</summary>
							<ul>
								<?php foreach ($row['outcomes'] as $key => $code): ?>
									<li class="<?= $code === 'pass' ? 'pass' : 'problem' ?>"><?= View::e(PluginTest::label($key)) ?>: <?= View::e(PluginTest::outcome($key, $code)) ?></li>
								<?php endforeach ?>
							</ul>
							<?php if ($row['notes'] !== ''): ?><p><?= View::e($row['notes']) ?></p><?php endif ?>
							<?php if ($launchable): ?>
								<form method="post"><input type="hidden" name="set" value="<?= View::e($row['set']) ?>"><button name="action" value="launch">Retest</button></form>
							<?php endif ?>
						</details></td>
					</tr>
				<?php endforeach ?>
			</tbody>
		</table>
		<?= View::pager(count($results)) ?>
	<?php endif ?>
<?php else: ?>
	<?php $state = $test->state() ?>
	<?php $hidden = '<input type="hidden" name="set" value="' . View::e($set) . '">' ?>
	<h2><?= View::e($set) ?><?= isset($titles[$set]) ? ': ' . View::e($titles[$set]) : '' ?> <small>(<?= View::e($version) ?>, profile <?= View::e($active['profile']) ?>)</small></h2>
	<form method="post" class="inline">
		<?= $hidden ?>
		<span id="running" <?= $active['open'] ? '' : 'hidden' ?>><span aria-busy="true">MAME is running.</span> <button name="action" value="stop" id="stop" class="secondary">Stop MAME</button></span>
		<span id="quit" <?= $active['open'] ? 'hidden' : '' ?>>MAME has quit. <button name="action" value="launch" class="secondary">Launch again</button></span>
	</form>
	<?php if ($queue !== null): ?>
		<form method="post" class="inline">
			<p>Queue <?= View::e(Pages::PLUGIN_QUEUES[$queue] ?? "list $queue") ?>: Save or Skip opens the next set.
				<button name="action" value="end" class="secondary outline" data-tooltip="Ends the queue without saving this set, stopping MAME if it runs">End queue</button></p>
		</form>
	<?php elseif ($active['back'] !== ''): ?>
		<p><small>Save or Skip goes back: <?= View::e(View::back($active['back'])) ?>.</small></p>
	<?php endif ?>
	<div class="grid">
		<article>
			<header><strong>Plugin</strong></header>
			<div id="live" data-open="<?= $active['open'] ? 1 : 0 ?>"><?php require __DIR__ . '/plugin-live.php' ?></div>
		</article>
		<article>
			<header><strong>Checklist</strong></header>
			<p><small>Test every row, even slots or players you did not expect: a row that does not work is a finding, pick what happened. Keys are MAME's defaults.</small></p>
			<form method="post">
				<?= $hidden ?>
				<table>
					<tbody id="rows"><?php require __DIR__ . '/plugin-rows.php' ?></tbody>
				</table>
				<label>Notes, issues or special cases <textarea name="notes" rows="2"></textarea></label>
				<div class="inline">
					<button name="action" value="save" id="save" <?= $queue !== null ? 'data-busy="Opening the next set…"' : '' ?> <?= $active['open'] ? 'disabled' : '' ?>>Save</button>
					<button name="action" value="skip" class="secondary" formnovalidate data-tooltip="Ends the test without saving, stopping MAME if it runs; the set's last test stays">Skip</button>
					<span id="open-rows" class="problem"></span>
				</div>
				<small>Quit MAME to save. Save replaces the set's last test: pass when every row passes, fail otherwise. Skip keeps the last test.</small>
			</form>
		</article>
	</div>
<?php endif ?>
