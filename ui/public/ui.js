// Run page: appends the log as it grows and refreshes the progress; reloads once the run ends.
'use strict';

const log = document.getElementById('log');
if (log && log.dataset.state === 'running') {
	const poll = async () => {
		const response = await fetch(`/run/log?name=${encodeURIComponent(log.dataset.run)}&offset=${log.dataset.offset}`);
		const data     = await response.json();
		const bottom   = window.innerHeight + window.scrollY >= document.body.scrollHeight - 10;
		log.append(data.log);
		log.dataset.offset = data.offset;
		if (bottom)
			window.scrollTo(0, document.body.scrollHeight);
		if (data.state !== 'running') {
			location.reload();
			return;
		}
		document.getElementById('progress').innerHTML = data.progress;
		setTimeout(poll, 2000);
	};
	setTimeout(poll, 2000);
}
