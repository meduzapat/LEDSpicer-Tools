<?php use LEDSpicerTools\Ui\View; ?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= View::e($title) ?> · LEDSpicer Tools</title>
	<link rel="stylesheet" href="/pico.min.css">
	<link rel="stylesheet" href="/ui.css">
	<script src="/ui.js" defer></script>
</head>
<body>
	<header class="container">
		<nav>
			<ul><li><strong>LEDSpicer Tools</strong></li></ul>
			<ul>
				<li><a href="/">Dashboard</a></li>
				<li><a href="/profiler">Profiler</a></li>
				<li><a href="/runs">Runs</a></li>
				<li><a href="/results">Results</a></li>
				<li><a href="/compare">Compare</a></li>
				<li><a href="/lists">Set lists</a></li>
				<li><a href="/seeds">Seeds</a></li>
				<li><a href="/plugin">Plugin test</a></li>
				<li><a href="/gamedata">gameData</a></li>
				<li><a href="/publish">Publish</a></li>
				<li><a href="/versions">MAME versions</a></li>
				<li><a href="/settings">Settings</a></li>
				<li><a href="<?= View::WIKI ?>Quick-start" target="_blank">Help</a></li>
			</ul>
		</nav>
	</header>
	<main class="container">
		<h1><?= View::e($title) ?><?php if ($help): ?> <a href="<?= View::WIKI . $help ?>" target="_blank" class="help" title="Help">?</a><?php endif ?></h1>
		<?= $content ?>
	</main>
</body>
</html>
