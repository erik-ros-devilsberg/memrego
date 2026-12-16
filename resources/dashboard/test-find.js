// How a spec finds a control: by its fixed name, never by its label (see
// .claude/rules/testing.md), so a label can change without breaking a test.

// The button (or link used as one) with this `data-action`, the first in scope.
export const action = (scope, name) => scope.find(`[data-action="${name}"]`);

// The names of the actions on offer in scope, in order.
export const actionNames = (scope) => scope.findAll('[data-action]').map((b) => b.attributes('data-action'));

// The tab with this `data-tab`.
export const tab = (scope, name) => scope.find(`[role="tab"][data-tab="${name}"]`);
