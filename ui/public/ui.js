// Run page: keeps the log's last lines as it grows and refreshes the progress; reloads once the run ends.
'use strict';

const log = document.getElementById('log');
if (log && log.dataset.state === 'running') {
	const poll = async () => {
		const response = await fetch(`/run/log?name=${encodeURIComponent(log.dataset.run)}&offset=${log.dataset.offset}`);
		const data     = await response.json();
		log.textContent    = (log.textContent + data.log).split('\n').slice(-log.dataset.tail - 1).join('\n');
		log.dataset.offset = data.offset;
		if (data.state !== 'running') {
			location.reload();
			return;
		}
		document.getElementById('progress').innerHTML = data.progress;
		setTimeout(poll, 2000);
	};
	setTimeout(poll, 2000);
}

// Seeds page: reloads while MAME is open, to show what the session wrote once it closes.
if (document.getElementById('reload'))
	setTimeout(() => location.reload(), 3000);

// Plugin test: refreshes what the plugin reports and ticks the rows it proves, keeping the marks made; once MAME
// quits, Save and Skip open. Save waits until every row is marked, unless one failed, as the server requires;
// Other opens its text.
const live = document.getElementById('live');
if (live) {
	const rows  = document.getElementById('rows');
	const save  = document.getElementById('save');
	const marks = () => [...rows.querySelectorAll('select')];
	const others = () => {
		for (const mark of marks()) {
			const other = mark.nextElementSibling;
			other.hidden = other.disabled = other.required = mark.value !== 'other';
		}
	};
	rows.onchange = others;
	const check = () => {
		others();
		const open = marks().filter((mark) => mark.value === '').map((mark) => mark.closest('tr').querySelector('td:nth-child(2)').firstChild.textContent);
		save.disabled = open.length > 0 && !marks().some((mark) => mark.value !== '' && mark.value !== 'pass');
		document.getElementById('open-rows').textContent = save.disabled ? 'Mark first: ' + open.join(', ') : '';
	};
	const quit = () => {
		document.getElementById('running').hidden = true;
		document.getElementById('quit').hidden    = false;
		rows.onchange = check;
		check();
	};
	const poll = async () => {
		const data = await (await fetch('/plugin/live')).json();
		live.innerHTML = data.live;
		// New rows come with a header (first boot, a DIP change): rebuilt, keeping the marks of the rows that stay.
		if (data.keys.join() !== [...rows.querySelectorAll('tr[data-row]')].map((row) => row.dataset.row).join()) {
			const kept = Object.fromEntries(marks().map((mark) => [mark.name, mark.value]));
			rows.innerHTML = data.rows;
			for (const mark of marks())
				if (mark.name in kept)
					mark.value = kept[mark.name];
			others();
		}
		for (const key of data.seen) {
			const row = rows.querySelector(`tr[data-row="${key}"]`);
			row.querySelector('.seen').textContent = '✓';
			const mark = row.querySelector('select');
			if (mark.value === '')
				mark.value = 'pass';
		}
		if (data.open)
			setTimeout(poll, 1000);
		else
			quit();
	};
	// Stop in the background: the next poll sees MAME gone, and the checklist stays as marked.
	document.getElementById('stop').onclick = (event) => {
		event.preventDefault();
		const form = new FormData(event.target.form);
		form.set('action', 'stop');
		fetch('/plugin', {method: 'POST', body: form});
	};
	if (live.dataset.open === '1')
		setTimeout(poll, 1000);
	else
		quit();
}

// Profiler: verify alone verifies; with a run option or hints it runs after the run, and its label says so. The plan
// above Start says what the run does. The hints list is a hidden input when there are no other results.
const flags = document.getElementById('flags');
if (flags) {
	const form    = flags.form;
	const box     = (name) => form.querySelector(`[name="${name}"]`);
	const runs    = [box('present'), box('force'), box('retry-errors'), box('hints')].filter((input) => input.type !== 'hidden');
	const label   = document.getElementById('verify-label');
	const plan    = document.getElementById('plan');
	const relabel = () => {
		const then  = runs.some((other) => other.type === 'checkbox' ? other.checked : other.value !== '');
		const list  = box('list').value;
		const typed = box('sets').value.trim() !== '';
		const scope = (list && typed ? `the sets of ${list} and the typed ones` : list ? `the sets of ${list}` : typed ? 'the typed sets' : 'all sets')
			+ (box('present').checked ? ' found in the rompath' : '');
		const hints = box('hints');
		label.textContent = then ? label.dataset.then : label.dataset.alone;
		plan.textContent = then || !box('verify').checked
			? `Discover ${scope}`
				+ (box('force').checked ? ' again, replacing their results' : box('retry-errors').checked ? ' with no result yet or an error' : ' with no result yet')
				+ (hints.value ? `, with hints from the ${hints.selectedOptions[0].text}` : '')
				+ (box('verify').checked ? ', then verify the new successes.' : '.')
			: `Verify the successes not verified yet among ${scope}; verified and failed sets are left out.`;
	};
	form.oninput = relabel;
	relabel();
	// Presets: tick their flags, untick the others; the user reviews and starts.
	for (const preset of document.querySelectorAll('[data-preset]'))
		preset.onclick = () => {
			const names = preset.dataset.preset.split(' ');
			for (const input of flags.querySelectorAll('input'))
				input.checked = names.includes(input.name);
			relabel();
			if (preset.dataset.focus)
				document.getElementById(preset.dataset.focus).focus();
		};
}

// Selects that reload their form's page on change (the plugin test's version: its set list follows).
for (const select of document.querySelectorAll('select[data-submit]'))
	select.onchange = () => select.form.submit();

// Path picker: a Browse button for every input with data-pick="dir" or "file", listing the server's directories.
const picker = document.createElement('dialog');
picker.innerHTML = '<article><header><strong class="path"></strong></header><ul class="entries"></ul>'
	+ '<footer><button class="secondary cancel">Cancel</button> <button class="select">Select this directory</button></footer></article>';
document.body.append(picker);
let target = null;

const browse = async (path) => {
	const files = target.dataset.pick === 'file';
	const data  = await (await fetch(`/browse?path=${encodeURIComponent(path)}${files ? '&files=1' : ''}`)).json();
	picker.querySelector('.path').textContent = data.path;
	picker.querySelector('.select').hidden = files;
	const list  = picker.querySelector('.entries');
	const entry = (label, action) => {
		const link = document.createElement('a');
		link.href        = '#';
		link.textContent = label;
		link.onclick     = (event) => { event.preventDefault(); action(); };
		const item = document.createElement('li');
		item.append(link);
		return item;
	};
	const join = (name) => (data.path === '/' ? '' : data.path) + '/' + name;
	list.replaceChildren(
		entry('..', () => browse(data.parent)),
		...data.dirs.map((name) => entry(name + '/', () => browse(join(name)))),
		...data.files.map((name) => entry(name, () => { target.value = join(name); picker.close(); }))
	);
	picker.querySelector('.select').onclick = () => { target.value = data.path; picker.close(); };
};

picker.querySelector('.cancel').onclick = () => picker.close();
for (const input of document.querySelectorAll('input[data-pick]')) {
	const button = document.createElement('button');
	button.type        = 'button';
	button.className   = 'secondary';
	button.textContent = 'Browse';
	button.onclick     = () => { target = input; browse(input.value); picker.showModal(); };
	input.after(button);
}

// Settings: login fields only for an address other computers can reach.
const host = document.getElementById('host');
if (host) {
	const login = document.getElementById('login');
	host.oninput = () => login.hidden = login.disabled = host.value === 'localhost' || host.value === '::1' || host.value.startsWith('127.');
}

// Set fields: suggest "<set>: <title>" as you type; a picked suggestion leaves the set name alone.
for (const field of document.querySelectorAll('input[data-sets]')) {
	const list = document.createElement('datalist');
	list.id = `${field.name}-sets`;
	field.after(list);
	field.setAttribute('list', list.id);
	field.autocomplete = 'off';
	let timer;
	field.addEventListener('input', () => {
		if ([...list.options].some((option) => option.value === field.value)) {
			field.value = field.value.split(': ')[0];
			return;
		}
		clearTimeout(timer);
		timer = setTimeout(async () => {
			const options = await (await fetch(`/sets?scope=${field.dataset.sets}&q=${encodeURIComponent(field.value)}`)).json();
			list.replaceChildren(...options.map((option) => new Option(option, option)));
		}, 200);
	});
}
