<?php use LEDSpicerTools\Ui\View; ?>
<?php if ($state['header'] === null): ?>
	<p aria-busy="true">Waiting for the plugin: MAME is booting, or the coinop plugin is not loaded.</p>
<?php else: ?>
	<p><strong>What to test</strong></p>
	<ul><?php foreach ($state['explain'] as $line): ?><li><?= View::e($line) ?></li><?php endforeach ?></ul>
	<details><summary>Raw header</summary><code><?= View::e($state['header']) ?></code></details>
	<table>
		<?php // A game with a counter reports credits, one without reports coins: never both. ?>
		<thead><tr><th>Player</th><th class="number"><?= $state['counter'] ? 'Credits' : 'Coins' ?></th><th class="number">Started</th></tr></thead>
		<tbody>
			<?php foreach ($state['players'] as $player => [$credits, $coins, $started]): ?>
				<tr><td><?= $player ?></td><td class="number"><?= $state['counter'] ? View::e($credits ?? '') : $coins ?></td><td class="number"><?= $started ?></td></tr>
			<?php endforeach ?>
		</tbody>
	</table>
<?php endif ?>
<pre><?= View::e(View::tail($state['events'])) ?></pre>
<?php if (!$test->active()['open'] && trim($state['log']) !== ''): ?>
	<small>MAME's output</small><pre><?= View::e(View::tail($state['log'])) ?></pre>
<?php endif ?>
