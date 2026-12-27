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

// Machines: a shape box offers only the values some DIP setting reaches with the boxes before it; a value no longer
// reached moves to the first one that is.
for (const form of document.querySelectorAll('[data-choices]')) {
	const choices = JSON.parse(form.dataset.choices);
	const boxes   = [...form.querySelectorAll('select[name^="shape["]')];
	const field   = box => box.name.slice(6, -1);
	const refresh = () => boxes.forEach((box, index) => {
		const reached = choices.filter(choice => boxes.slice(0, index).every(earlier => (choice[field(earlier)] ?? '') === earlier.value));
		for (const option of box.options)
			option.disabled = !reached.some(choice => (choice[field(box)] ?? '') === option.value);
		if (box.selectedOptions[0].disabled)
			box.value = [...box.options].find(option => !option.disabled).value;
	});
	form.addEventListener('change', refresh);
	refresh();
}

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
// above Start says what the run does; the game state search takes force and retry-errors for its own results. The
// hints list is a hidden input when there are no other results.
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
		plan.textContent = box('playing').checked
			? `Find the game state of the verified sets among ${scope}`
				+ (box('force').checked ? ', replacing their playing results.' : box('retry-errors').checked ? ' with no playing result yet or an error.' : ' with no playing result yet.')
				+ (box('verify').checked ? ' Verify runs on its own: untick one.' : '')
			: then || !box('verify').checked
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

// Fields that send their form on change: Home's results, the plugin test's version.
for (const field of document.querySelectorAll('[data-submit]'))
	field.onchange = () => field.form.submit();

// Run page: copies the command shown. The selection works on a LAN address too, where the clipboard API does not.
document.getElementById('copy')?.addEventListener('click', (event) => {
	getSelection().selectAllChildren(document.getElementById('command'));
	document.execCommand('copy');
	event.target.textContent = 'Copied';
});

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

// Wide tables: a Columns menu over the headings marked data-column (others always show), those marked data-hidden
// off at first, and Expand to the window's width (a .table-bar right above holds them); both kept per table in this browser.
for (const table of document.querySelectorAll('table[data-columns]')) {
	const wrap     = table.parentElement;
	const key      = `table:${table.dataset.columns}`;
	const headings = [...table.tHead.rows[0].cells];
	const columns  = headings.filter((th) => th.dataset.column);
	const state    = JSON.parse(localStorage.getItem(key)) ?? {shown: columns.filter((th) => !('hidden' in th.dataset)).map((th) => th.dataset.column), expanded: false};
	const style    = document.head.appendChild(document.createElement('style'));
	const apply    = () => {
		style.textContent = headings.map((th, index) => !th.dataset.column || state.shown.includes(th.dataset.column) ? ''
			: `table[data-columns="${table.dataset.columns}"] tr > :nth-child(${index + 1}) { display: none; }`).join('\n');
		wrap.classList.toggle('expanded', state.expanded);
		expand.textContent = state.expanded ? 'Shrink' : 'Expand';
		localStorage.setItem(key, JSON.stringify(state));
	};
	const tools  = document.createElement('div');
	tools.className = 'table-tools';
	tools.innerHTML = '<details class="dropdown"><summary role="button" class="secondary outline">Columns</summary><ul></ul></details>'
		+ '<button type="button" class="secondary outline"></button>';
	const expand = tools.querySelector('button');
	for (const th of columns) {
		const item = document.createElement('li');
		item.innerHTML = '<label><input type="checkbox"> </label>';
		item.querySelector('label').append(th.dataset.column);
		const box = item.querySelector('input');
		box.checked  = state.shown.includes(th.dataset.column);
		box.onchange = () => {
			state.shown = columns.map((heading) => heading.dataset.column).filter((column) => column === th.dataset.column ? box.checked : state.shown.includes(column));
			apply();
		};
		tools.querySelector('ul').append(item);
	}
	expand.onclick = () => {
		state.expanded = !state.expanded;
		apply();
	};
	// A bar right above the table (its count, its buttons) takes the tools on its right.
	const bar = wrap.previousElementSibling;
	if (bar?.classList.contains('table-bar'))
		bar.append(tools);
	else
		wrap.before(tools);
	apply();
}

// Cache page: stands in for the page asked for while MAME's cache is rebuilt; reloading opens that page once it is ready.
if (document.querySelector('[data-reload]'))
	setTimeout(() => location.reload(), 1000);

// Prune page: Open in MAME posts in the background, so the ticks not saved yet stay; the status line says what happened.
for (const button of document.querySelectorAll('button[data-open]'))
	button.addEventListener('click', event => {
		event.preventDefault();
		const body   = new FormData();
		const status = document.getElementById('mame-status');
		const set    = button.value.slice('test:'.length);
		body.set('action', button.value);
		fetch(location.href, { method: 'POST', body }).then(response => {
			status.hidden = false;
			status.removeAttribute('aria-busy');
			status.className   = response.ok ? '' : 'problem';
			status.textContent = response.ok
				? `MAME opens ${set} on a throwaway copy of its Deployment files. Quit with Esc.`
				: `MAME is already open: quit it first, then open ${set}.`;
		});
	});

// Every form: a field the browser refuses on submit gets Pico's red border until it is edited again.
document.addEventListener('invalid', (event) => event.target.setAttribute('aria-invalid', 'true'), true);
document.addEventListener('input', (event) => event.target.removeAttribute?.('aria-invalid'), true);

// Every form: the pressed button spins (and says its data-busy text) while the next page loads; the form's buttons
// wait, so nothing is sent twice. Disabled after the submit starts: a disabled button would not send its value.
document.addEventListener('submit', (event) => {
	const button = event.submitter;
	if (!button)
		return;
	setTimeout(() => {
		for (const other of event.target.querySelectorAll('button'))
			other.disabled = true;
		button.setAttribute('aria-busy', 'true');
		if (button.dataset.busy)
			button.textContent = button.dataset.busy;
	});
});
// Back to a page the browser kept: its buttons would still be spinning.
window.addEventListener('pageshow', (event) => event.persisted && location.reload());
