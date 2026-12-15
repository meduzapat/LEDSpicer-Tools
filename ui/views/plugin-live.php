<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($state['header'] === null): ?>
	<p aria-busy="true">Waiting for the plugin: MAME is booting, or the coinop plugin is not loaded.</p>
<?php else: ?>
	<p><small>Header</small><br><code><?= View::e($state['header']) ?></code></p>
	<table>
		<thead><tr><th>Player</th><th class="number">Credits</th><th class="number">Coins</th><th class="number">Started</th></tr></thead>
		<tbody>
			<?php foreach ($state['players'] as $player => [$credits, $coins, $started]): ?>
				<tr><td><?= $player ?></td><td class="number"><?= View::e($credits ?? '') ?></td><td class="number"><?= $coins ?></td><td class="number"><?= $started ?></td></tr>
			<?php endforeach ?>
		</tbody>
	</table>
<?php endif ?>
<pre><?= View::e(View::tail($state['events'])) ?></pre>
<?php if (!$test->active()['open'] && trim($state['log']) !== ''): ?>
	<small>MAME's output</small><pre><?= View::e(View::tail($state['log'])) ?></pre>
<?php endif ?>
