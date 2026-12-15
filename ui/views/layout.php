<?php use LEDSpicerTools\Ui\View; ?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="utf-8">
	<meta name="viewport" content="width=device-width, initial-scale=1">
	<title><?= View::e($title) ?> · LEDSpicer Tools</title>
	<link rel="icon" href="/favicon.png">
	<link rel="stylesheet" href="/pico.min.css">
	<link rel="stylesheet" href="/ui.css">
	<script src="/ui.js" defer></script>
</head>
<body>
	<header class="container">
		<nav>
			<ul><li><a href="/" class="brand"><img src="/logo.png" alt="" class="logo"> LEDSpicer Tools</a></li></ul>
			<ul>
				<?php foreach (View::NAV as $path => [$label, $name]): ?>
					<li><a href="<?= $path ?>"><img src="/icons/<?= $name ?>.png" alt="" class="icon"><?= $label ?></a></li>
				<?php endforeach ?>
				<li><a href="<?= View::WIKI ?>Quick-start" target="_blank"><img src="/icons/help.png" alt="" class="icon">Help</a></li>
			</ul>
		</nav>
	</header>
	<main class="container">
		<h1><?php if ($icon): ?><img src="/icons/<?= $icon ?>.png" alt="" class="title-icon"><?php endif ?><?= View::e($title) ?><?php if ($help): ?> <a href="<?= View::WIKI . $help ?>" target="_blank" class="help" title="Help">?</a><?php endif ?></h1>
		<?= $content ?>
	</main>
</body>
</html>
