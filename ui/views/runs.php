<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($current): ?>
	<p>Current: <a href="/run?name=current"><?= View::e($current->title()) ?></a> (<?= $current->state()->value ?>)</p>
<?php endif ?>
<table>
	<thead><tr><th>Started</th><th>Run</th><th>State</th><th>Exit</th></tr></thead>
	<tbody>
		<?php foreach ($history as $run): ?>
			<tr>
				<td><?= date('Y-m-d H:i', $run->started()) ?></td>
				<td><a href="/run?name=<?= View::e($run->name()) ?>"><?= View::e($run->title()) ?></a></td>
				<td><?= $run->state()->value ?></td>
				<td><?= $run->exitCode() ?></td>
			</tr>
		<?php endforeach ?>
	</tbody>
</table>
