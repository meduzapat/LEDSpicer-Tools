<?php use LEDSpicerTools\Ui\View; ?>
<p><a href="/results"><?= View::e($folder) ?> results</a> · <a href="/plugin?<?= View::e(http_build_query(['set' => $row['set']])) ?>">Test plugin</a> · <a href="/seeds?<?= View::e(http_build_query(['tab' => 'set', 'set' => $row['set']])) ?>">Seed this set</a></p>
<table>
	<?php foreach ($row as $column => $value): ?>
		<tr><th><?= View::e($column) ?></th><td><?= View::e($value) ?></td></tr>
	<?php endforeach ?>
</table>
<?php if ($log !== null): ?>
	<h2>Log</h2>
	<pre><?= View::e($log) ?></pre>
<?php endif ?>
