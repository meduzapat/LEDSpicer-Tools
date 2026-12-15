<?php use LEDSpicerTools\Ui\View; ?>
<p><a href="/results?version=<?= View::e($folder) ?>"><?= View::e($folder) ?></a> · <a href="/plugin?<?= View::e(http_build_query(['version' => $folder, 'set' => $row['set']])) ?>">Test plugin</a></p>
<table>
	<?php foreach ($row as $column => $value): ?>
		<tr><th><?= View::e($column) ?></th><td><?= View::e($value) ?></td></tr>
	<?php endforeach ?>
</table>
<?php if ($log !== null): ?>
	<h2>Log</h2>
	<pre><?= View::e($log) ?></pre>
<?php endif ?>
