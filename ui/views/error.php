<?php use LEDSpicerTools\Ui\View; ?>
<article>
	<p><strong><?= View::e($error->getMessage()) ?></strong></p>
	<pre><?= View::e($error::class . "\n" . $error->getTraceAsString()) ?></pre>
</article>
