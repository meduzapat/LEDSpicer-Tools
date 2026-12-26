<?php use LEDSpicerTools\Ui\Lists, LEDSpicerTools\Ui\View; ?>
<?php if ($current && $current->state() === \LEDSpicerTools\Ui\RunState::Running): ?>
	<p>A run is in progress: <a href="/run?name=current"><?= View::e($current->title()) ?></a>.</p>
<?php elseif ($folder === null): ?>
	<p><a href="/settings">Set the MAME directory</a> first.</p>
<?php else: ?>
	<?php $presets = [
		'Profile new sets'     => [['present'], 'Sets in your rompath with no result yet: the first run on a MAME version (pick Hints from), or after adding ROMs', ''],
		'Profile all again'    => [['force'], 'Every set again, replacing its result: after a profiler update', ''],
		'Verify results'       => [['verify'], 'Checks new successes once more; only verified ones go to credits.dat', ''],
		'Retry failed sets'    => [['retry-errors'], 'Sets whose last run ended in a timeout or crash', ''],
		'Profile a list again' => [['force'], 'The sets of a list, replacing their results: rerun lists, freshly prepared sets', 'list'],
		'Find game state'      => [['playing'], 'Verified sets with no playing result yet: plays two games each to find the byte that tells attract from play', ''],
	] ?>
	<p class="inline">
		<?php foreach ($presets as $name => [$flags, $tip, $focus]): ?>
			<button type="button" class="outline" data-preset="<?= implode(' ', $flags) ?>" data-focus="<?= $focus ?>" data-tooltip="<?= View::e($tip) ?>"><?= View::e($name) ?></button>
		<?php endforeach ?>
	</p>
	<form method="post">
		<p>Runs on <?= View::e($folder) ?>.</p>
		<label>Set list
			<select name="list" id="list">
				<option value="">None</option>
				<?php foreach ($lists as $name => $count): ?>
					<option value="<?= View::e($name) ?>" <?= $name === $list ? 'selected' : '' ?>><?= View::e(Lists::label($name) . " ($count)") ?></option>
				<?php endforeach ?>
			</select>
		</label>
		<label>Sets <small>(added to the list; neither: all)</small>
			<textarea name="sets" rows="4" placeholder="One per line, or separated by commas"></textarea>
		</label>
		<fieldset id="flags">
			<label data-tooltip="Skips sets whose ROMs (or parent's) are not in the rompath"><input type="checkbox" name="present"> Only sets found in the rompath</label>
			<label data-tooltip="Otherwise sets with a result are skipped; the new result replaces the old"><input type="checkbox" name="force"> Run sets that already have a result</label>
			<label data-tooltip="Timeouts and crashes run again; other results are kept"><input type="checkbox" name="retry-errors"> Run sets whose result is an error</label>
			<label data-tooltip="Re-runs new successes checking only their own result; credits.dat takes verified ones only. With the options above, after the run, on the same sets"><input type="checkbox" name="verify"> <span id="verify-label" data-alone="Verify successes not verified yet" data-then="Then verify the new successes">Verify successes not verified yet</span></label>
			<label data-tooltip="Verified successes only, two games each: the byte that tells attract from play goes to credits.dat as game=. Slow: up to an hour a set. Not with verify"><input type="checkbox" name="playing"> Find the game state</label>
		</fieldset>
		<div class="grid">
			<label data-tooltip="MAME processes at once; lower it if big sets run out of memory">Jobs <input name="jobs" type="number" min="1" value="<?= $jobs ?>" placeholder="CPU count"></label>
			<label data-tooltip="Real time a set may take before it counts as a timeout">Timeout, s <input name="timeout" type="number" min="1" placeholder="600"></label>
			<label data-tooltip="Game time a set may use; slow-booting games need more">Emulated seconds <input name="seconds" type="number" min="1" placeholder="300"></label>
			<label data-tooltip="Sets whose MAME driver is below it are not run, and their results are removed">Lowest driver status
				<select name="status">
					<option value="">imperfect (default)</option>
					<option>good</option>
					<option>preliminary</option>
				</select>
			</label>
		</div>
		<?php if ($hints): ?>
			<label data-tooltip="Another MAME version's results: their counter locations are tried after the set's own, so a first run on a new version is faster">Hints from
				<select name="hints">
					<option value="">None</option>
					<?php foreach ($hints as $other): ?>
						<option value="<?= View::e("$work/results/$other/results.tsv") ?>"><?= View::e($other) ?> results</option>
					<?php endforeach ?>
				</select>
			</label>
		<?php else: ?>
			<input type="hidden" name="hints" value="">
		<?php endif ?>
		<label data-tooltip="Added to every MAME command, e.g. -nodrc">Extra MAME arguments <input name="extra"></label>
		<p id="plan"></p>
		<button>Start</button>
	</form>
<?php endif ?>
