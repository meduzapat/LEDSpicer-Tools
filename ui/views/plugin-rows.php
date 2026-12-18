<?php use LEDSpicerTools\Common\PluginTests, LEDSpicerTools\Ui\PluginTest, LEDSpicerTools\Ui\View; ?>
<?php $active = $test->active() ?>
<?php $last = $test->results($active['version'])[$active['set']]['outcomes'] ?? [] ?>
<?php foreach ($state['rows'] as $key => [$label, $hint, $seen]): ?>
	<tr data-row="<?= $key ?>">
		<td class="seen"><?= $seen ? '✓' : '○' ?></td>
		<td><?= View::e($label) ?><br><small><?= View::e($hint) ?></small>
			<?php if (isset($last[$key])): ?><br><small class="<?= $last[$key] === 'pass' ? 'pass' : 'problem' ?>">Last: <?= View::e(PluginTest::outcome($key, $last[$key])) ?></small><?php endif ?>
		</td>
		<td>
			<select name="outcomes[<?= $key ?>]">
				<option value="" disabled <?= $seen ? '' : 'selected' ?>>Select</option>
				<option value="pass" <?= $seen ? 'selected' : '' ?>>Pass</option>
				<?php foreach (PluginTests::OUTCOMES[rtrim($key, '0123456789')] as $code => $outcome): ?>
					<option value="<?= $code ?>"><?= View::e($outcome) ?></option>
				<?php endforeach ?>
				<option value="other">Other</option>
			</select>
			<input name="others[<?= $key ?>]" placeholder="What happened" hidden disabled>
		</td>
	</tr>
<?php endforeach ?>
<?php if (!$state['rows']): ?><tr><td>The checklist comes with the plugin's header.</td></tr><?php endif ?>
