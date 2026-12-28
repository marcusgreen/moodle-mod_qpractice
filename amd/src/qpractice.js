// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * JavaScript code for the qpractice activity.
 *
 * @subpackage qpractice
 * @copyright  2024 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import {getStrings} from 'core/str';
import Templates from 'core/templates';
import Notification from 'core/notification';

const SELECTORS = {
    category: 'input[type="checkbox"][data-qp-category]',
    bank: '.qp-otherbank',
    row: '.fitem',
    tools: '[data-region="qp-category-tools"]',
    total: '[data-region="qp-category-total"]',
    branchCount: '[data-region="qp-branch-count"]',
    filter: '[data-action="qp-filter"]',
    selectAll: '[data-action="qp-select-all"]',
    clearAll: '[data-action="qp-clear-all"]',
};

/**
 * Reveal the categories of the question bank chosen from the dropdown.
 */
const setupOtherBanks = () => {
    const select = document.getElementById('id_otherbankselect');
    if (!select) {
        return;
    }
    const blocks = document.querySelectorAll(SELECTORS.bank);
    const update = () => {
        blocks.forEach(block => {
            block.hidden = block.id !== 'qp-otherbank-' + select.value;
        });
    };
    select.addEventListener('change', update);
    update();
};

/**
 * Put text in the form used to compare it with the filter, ignoring case and accents.
 *
 * @param {String} text
 * @returns {String}
 */
const normalise = text => text.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();

/**
 * Read the category tree from the checkboxes.
 *
 * @param {HTMLElement} form
 * @returns {Object[]} Categories in the order shown, each with its checkbox, row and descendants.
 */
const readCategories = form => {
    const byId = new Map();
    const categories = [...form.querySelectorAll(SELECTORS.category)].map(checkbox => {
        const category = {
            checkbox,
            row: checkbox.closest(SELECTORS.row),
            bank: checkbox.closest(SELECTORS.bank),
            name: checkbox.dataset.qpName,
            searchName: normalise(checkbox.dataset.qpName),
            hasQuestions: Number(checkbox.dataset.qpCount) > 0,
            parent: byId.get(checkbox.dataset.qpParent),
            descendants: [],
            matches: true,
            count: null,
        };
        byId.set(checkbox.dataset.qpCategory, category);
        for (let ancestor = category.parent; ancestor; ancestor = ancestor.parent) {
            ancestor.descendants.push(category);
        }
        return category;
    });
    return categories;
};

/**
 * Count the selected categories. Empty ones only count towards the total when selected.
 *
 * @param {Object[]} categories
 * @returns {{selected: Number, total: Number}}
 */
const countSelected = categories => ({
    selected: categories.filter(c => c.checkbox.checked).length,
    total: categories.filter(c => c.checkbox.checked || c.hasQuestions).length,
});

/**
 * Set up the tools for selecting several categories at once.
 */
const setupCategories = async() => {
    const tools = document.querySelector(SELECTORS.tools);
    if (!tools) {
        return;
    }
    const form = tools.closest('form');
    const categories = readCategories(form);
    if (!categories.length) {
        return;
    }
    const parents = categories.filter(c => c.descendants.length);
    const filter = tools.querySelector(SELECTORS.filter);
    const selectAll = tools.querySelector(SELECTORS.selectAll);
    const clearAll = tools.querySelector(SELECTORS.clearAll);
    const total = tools.querySelector(SELECTORS.total);
    const isShownBank = category => !category.bank || !category.bank.hidden;
    let updateNumber = 0;

    const update = async() => {
        const thisUpdate = ++updateNumber;
        const filtering = normalise(filter.value) !== '';
        const shown = categories.filter(isShownBank);
        const other = categories.filter(c => !isShownBank(c) && c.checkbox.checked).length;
        const component = 'mod_qpractice';
        const [selectLabel, clearLabel, totalText, otherText, noneText, ...branchTexts] = await getStrings([
            {key: filtering ? 'categoryselectmatches' : 'categoryselectall', component},
            {key: filtering ? 'categoryclearmatches' : 'categoryclearall', component},
            {key: 'categorytotal', component, param: countSelected(shown)},
            {key: 'categorytotalother', component, param: other},
            {key: 'categoryfilternone', component},
            ...parents.map(c => ({key: 'categorybranchcount', component, param: countSelected(c.descendants)})),
        ]);
        if (thisUpdate !== updateNumber) {
            // A later change is already being shown.
            return;
        }
        selectAll.textContent = selectLabel;
        clearAll.textContent = clearLabel;
        const status = [totalText];
        if (other) {
            status.push(otherText);
        }
        if (filtering && !shown.some(c => c.matches)) {
            status.unshift(noneText);
        }
        total.textContent = status.join(' ');
        parents.forEach((c, i) => {
            c.count.textContent = branchTexts[i];
        });
    };

    const applyFilter = () => {
        const text = normalise(filter.value);
        categories.forEach(c => {
            c.matches = c.searchName.includes(text);
        });
        categories.forEach(c => {
            c.row.classList.toggle('d-none', !c.matches && !c.descendants.some(d => d.matches));
        });
        return update();
    };

    /**
     * Select or clear categories. Empty categories can be cleared but not selected.
     *
     * @param {Object[]} toSelect
     * @param {Object[]} toClear
     */
    const change = (toSelect, toClear) => {
        const changed = [
            ...toSelect.filter(c => c.hasQuestions && !c.checkbox.checked),
            ...toClear.filter(c => c.checkbox.checked),
        ];
        changed.forEach(c => {
            c.checkbox.checked = !c.checkbox.checked;
        });
        if (changed.length) {
            // One event is enough to update the counts and mark the form as changed.
            changed[0].checkbox.dispatchEvent(new Event('change', {bubbles: true}));
        }
    };

    await Promise.all(parents.map(async c => {
        const {html, js} = await Templates.renderForPromise('mod_qpractice/category_branch', {name: c.name});
        Templates.appendNodeContents(c.checkbox.parentElement, html, js);
        const branch = c.checkbox.parentElement.querySelector('.qp-category-branch');
        c.count = branch.querySelector(SELECTORS.branchCount);
        branch.addEventListener('click', e => {
            switch (e.target.closest('[data-action]')?.dataset.action) {
                case 'qp-branch-all':
                    change([c, ...c.descendants], []);
                    break;
                case 'qp-branch-inside':
                    change(c.descendants, [c]);
                    break;
                case 'qp-branch-clear':
                    change([], [c, ...c.descendants]);
                    break;
            }
        });
    }));

    const targets = () => categories.filter(c => isShownBank(c) && c.matches);
    selectAll.addEventListener('click', () => change(targets(), []));
    clearAll.addEventListener('click', () => change([], targets()));
    filter.addEventListener('input', () => applyFilter().catch(Notification.exception));
    filter.addEventListener('keydown', e => {
        if (e.key === 'Enter') {
            // Do not submit the settings form.
            e.preventDefault();
        }
    });
    form.addEventListener('change', e => {
        if (e.target.matches(SELECTORS.category) || e.target.id === 'id_otherbankselect') {
            update().catch(Notification.exception);
        }
    });

    await applyFilter();
    tools.hidden = false;
};

/**
 * Keep each "Category to go to" list to the categories of the other stages in the path.
 */
const setupGotoCategories = () => {
    const getStages = () => [...document.querySelectorAll('select[name^="pathstagecategory["]')];
    const form = getStages()[0]?.closest('form');
    if (!form) {
        return;
    }
    const update = () => {
        const stages = getStages();
        form.querySelectorAll('select[name^="pathstagegotocategory["]').forEach(select => {
            const ownName = select.name.replace('pathstagegotocategory', 'pathstagecategory');
            const own = stages.find(stage => stage.name === ownName)?.value;
            const chosen = select.value;
            const options = new Map();
            stages.forEach(stage => {
                if (stage.value && stage.value !== own) {
                    options.set(stage.value, stage.selectedOptions[0].text);
                }
            });
            if (chosen && !options.has(chosen)) {
                // Leave a choice that is no longer valid for the teacher to change; saving reports it.
                options.set(chosen, select.selectedOptions[0].text);
            }
            // The first option is the empty choice.
            select.length = 1;
            options.forEach((text, value) => select.add(new Option(text, value)));
            select.value = chosen;
        });
    };
    form.addEventListener('change', e => {
        if (e.target.name?.startsWith('pathstagecategory[')) {
            update();
        }
    });
    update();
};

export const init = () => {
    setupGotoCategories();
    setupOtherBanks();
    setupCategories().catch(Notification.exception);
};
