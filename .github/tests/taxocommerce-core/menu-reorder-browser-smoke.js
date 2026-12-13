/* Execute the real browser script using a minimal DOM fixture. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');
const vm = require('node:vm');
const source = fs.readFileSync(path.resolve(__dirname, '../../../taxocommerce-core/assets/menu-editor.js'), 'utf8');
function fixture(kind, input) {
    const dirty = {hidden: true};
    const listeners = {};
    const make = (data) => {
        const row = {
            dataset: {tcMenuId: String(data.id), tcMenuGroup: data.group, tcMenuPath: data.path},
            className: 'tc-menu-depth-' + (data.depth || 0),
            order: {value: String(data.order), addEventListener() {}},
            parent: {value: String(data.parent || 0), addEventListener() {}},
            hasAttribute(name) { return name === 'data-tc-menu-id'; },
            querySelector(selector) {
                if (selector === '[data-tc-menu-order]') return this.order;
                if (selector === '[data-tc-menu-parent]') return kind === 'classic' ? this.parent : null;
                return this.buttons.find(btn => !btn.disabled && (!selector.includes('="') || selector.includes('="' + btn.dataset.tcMenuMove + '"'))) || null;
            },
            querySelectorAll(selector) { return selector === '[data-tc-menu-move]' ? this.buttons : []; }
        };
        row.buttons = [-1, 1].map(delta => ({
            dataset: {tcMenuMove: String(delta)}, disabled: true, focused: false,
            closest(selector) { return selector === '[data-tc-menu-id]' ? row : this; },
            focus() { this.focused = true; }
        }));
        return row;
    };
    const list = {
        dataset: {tcMenuReorder: kind}, children: input.map(make),
        addEventListener(event, callback) { listeners[event] = callback; },
        appendChild(row) { this.children.splice(this.children.indexOf(row), 1); this.children.push(row); }
    };
    const document = {
        getElementById(id) { return id === 'tc-menu-save-form' ? {addEventListener() {}} : null; },
        querySelector(selector) { return selector === '[data-tc-menu-unsaved]' ? dirty : null; },
        querySelectorAll(selector) { return selector === '[data-tc-menu-reorder]' ? [list] : []; }
    };
    vm.runInNewContext(source, {document, tcMenuEditor: {}});
    return {
        list, dirty, row(id) {return list.children.find(row => row.dataset.tcMenuId === String(id));},
        move(id, delta) {listeners.click({target: this.row(id).buttons[delta < 0 ? 0 : 1]});},
        refresh() {listeners.change();},
        ids() {return list.children.map(row => row.dataset.tcMenuId).join(',');},
        ranks() {return list.children.map(row => row.order.value).join(',');}
    };
}
const classic = fixture('classic', [
    {id: 1, parent: 0, order: 1}, {id: 2, parent: 1, order: 2, depth: 1},
    {id: 3, parent: 1, order: 3, depth: 1}, {id: 4, parent: 0, order: 4},
    {id: 5, parent: 4, order: 5, depth: 1}
]);
assert.equal(classic.row(1).buttons[0].disabled, true);
assert.equal(classic.row(4).buttons[1].disabled, true);
classic.move(1, 1);
assert.equal(classic.ids(), '4,5,1,2,3');
assert.equal(classic.ranks(), '1,2,3,4,5');
assert.equal(classic.row(2).parent.value, '1');
assert.equal(classic.dirty.hidden, false);
classic.move(3, -1);
assert.equal(classic.ids(), '4,5,1,3,2');
classic.row(4).parent.value = '5'; classic.refresh();
assert.ok(classic.list.children.every(row => row.buttons.every(btn => btn.disabled)), 'cycle disables movement');
classic.move(1, -1);
assert.equal(classic.ids(), '4,5,1,3,2');

const blocks = fixture('blocks', [
    {id: 0, group: 'root', path: 'root/0', order: 0},
    {id: 1, group: 'root/0', path: 'root/0/0', order: 0, depth: 1},
    {id: 2, group: 'root/0', path: 'root/0/2', order: 1, depth: 1},
    {id: 3, group: 'root/1', path: 'root/1/0', order: 0},
    {id: 4, group: 'root', path: 'root/2', order: 1},
    {id: 5, group: 'root/2', path: 'root/2/0', order: 0, depth: 1}
]);
assert.equal(blocks.row(3).buttons.every(btn => btn.disabled), true);
blocks.move(4, -1);
assert.equal(blocks.ids(), '4,5,3,0,1,2');
assert.equal(blocks.ranks(), '0,0,0,1,0,1');
blocks.move(2, -1);
assert.equal(blocks.ids(), '4,5,3,0,2,1');
assert.equal(blocks.ranks(), '0,0,0,1,0,1');
blocks.move(0, -1);
assert.equal(blocks.ids(), '0,2,1,3,4,5');
assert.equal(blocks.dirty.hidden, false);
console.log('PASS: real menu-editor.js sibling moves, subtree retention, fixed opaque groups, ranks, limits and dirty state');
