<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($current && $current->state() === \LEDSpicerTools\Ui\RunState::Running): ?>
	<p>A run is in progress: <a href="/run?name=current"><?= View::e($current->title()) ?></a>.</p>
<?php elseif (!$versions): ?>
	<p><a href="/versions">Add a MAME version</a> first.</p>
<?php else: ?>
	<form method="post">
		<fieldset>
			<legend>MAME versions, run one after another</legend>
			<?php foreach ($versions as $folder => $path): ?>
				<label><input type="checkbox" name="versions[]" value="<?= View::e($folder) ?>"> <?= View::e($folder) ?></label>
			<?php endforeach ?>
		</fieldset>
		<label>Set list
			<select name="list">
				<option value="">None</option>
				<?php foreach ($lists as $name => $count): ?>
					<option value="<?= View::e($name) ?>" <?= $name === $list ? 'selected' : '' ?>><?= View::e("$name ($count)") ?></option>
				<?php endforeach ?>
			</select>
		</label>
		<label>Sets <small>(added to the list; neither: all)</small>
			<textarea name="sets" rows="4" placeholder="One per line, or separated by commas"></textarea>
		</label>
		<fieldset>
			<label><input type="checkbox" name="present"> Only sets found in the rompath</label>
			<label><input type="checkbox" name="force"> Run sets that already have a result</label>
			<label><input type="checkbox" name="retry-errors"> Run sets whose result is an error</label>
			<label><input type="checkbox" name="verify"> Verify successes not verified yet</label>
			<label><input type="checkbox" name="dat"> Write credits.dat only, run nothing</label>
		</fieldset>
		<div class="grid">
			<label>Jobs <input name="jobs" type="number" min="1" value="<?= $jobs ?>" placeholder="CPU count"></label>
			<label>Timeout, s <input name="timeout" type="number" min="1" placeholder="600"></label>
			<label>Emulated seconds <input name="seconds" type="number" min="1" placeholder="300"></label>
			<label>Lowest driver status
				<select name="status">
					<option value="">imperfect (default)</option>
					<option>good</option>
					<option>preliminary</option>
				</select>
			</label>
		</div>
		<label>Extra MAME arguments <input name="extra"></label>
		<button>Start</button>
	</form>
<?php endif ?>
