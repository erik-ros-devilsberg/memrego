// The pop-ups open now, the top one last. Escape closes only the top one, so a
// confirmation over a dialog goes first and the dialog stays.
const open = [];

export const opened = (id) => { open.push(id); };
export const closed = (id) => { open.splice(open.indexOf(id), 1); };
export const isTop = (id) => open.at(-1) === id;
