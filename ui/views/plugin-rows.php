<?php use LEDSpicerTools\Ui\PluginTest, LEDSpicerTools\Ui\View; ?>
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
<?php if (!$state['rows']): ?><tr><td>The checklist comes with the plugin's header.</td></tr><?php endif ?>
