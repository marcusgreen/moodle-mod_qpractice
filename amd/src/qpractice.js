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
import Pending from 'core/pending';

/** Sent to the form when its question banks have been replaced. */
const BANKS_CHANGED = 'mod_qpractice/banksChanged';

const SELECTORS = {
    category: 'input[type="checkbox"][data-qp-category]',
    bank: '.qp-otherbank',
    row: '.fitem',
    tools: '[data-region="qp-category-tools"]',
    total: '[data-region="qp-category-total"]',
    branch: '.qp-category-branch',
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
    const form = select.closest('form');
    const pathMode = form.querySelector('input[type="checkbox"][name="pathmode"]');
    const update = () => {
        form.querySelectorAll(SELECTORS.bank).forEach(block => {
            // The form's own rules hide the categories in path mode, but not those added later.
            block.hidden = pathMode.checked || block.id !== 'qp-otherbank-' + select.value;
        });
        select.closest(SELECTORS.row).classList.toggle('d-none', !select.options.length);
    };
    select.addEventListener('change', update);
    pathMode.addEventListener('change', update);
    form.addEventListener(BANKS_CHANGED, update);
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
    const bankSelect = document.getElementById('id_otherbankselect');
    let categories = [];
    let parents = [];
    const filter = tools.querySelector(SELECTORS.filter);
    const selectAll = tools.querySelector(SELECTORS.selectAll);
    const clearAll = tools.querySelector(SELECTORS.clearAll);
    const total = tools.querySelector(SELECTORS.total);
    const isShownBank = category => !category.bank || category.bank.id === 'qp-otherbank-' + bankSelect.value;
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

    /**
     * Read the categories on the form, and add a menu to each parent that has none yet.
     */
    const load = async() => {
        const loaded = readCategories(form);
        const loadedParents = loaded.filter(c => c.descendants.length);
        await Promise.all(loadedParents.map(async c => {
            const holder = c.checkbox.parentElement;
            if (!holder.querySelector(SELECTORS.branch)) {
                const {html, js} = await Templates.renderForPromise('mod_qpractice/category_branch', {name: c.name});
                // Another load may have added it in the meantime.
                if (!holder.querySelector(SELECTORS.branch)) {
                    Templates.appendNodeContents(holder, html, js);
                }
            }
            c.count = holder.querySelector(SELECTORS.branchCount);
        }));
        categories = loaded;
        parents = loadedParents;
        await applyFilter();
        tools.hidden = !categories.length;
    };

    form.addEventListener('click', e => {
        const action = e.target.closest(SELECTORS.branch + ' [data-action]')?.dataset.action;
        const c = action && parents.find(parent => parent.row === e.target.closest(SELECTORS.row));
        if (!c) {
            return;
        }
        switch (action) {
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

    form.addEventListener(BANKS_CHANGED, () => load().catch(Notification.exception));

    await load();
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

/**
 * Replace the question banks on the form with those of another copy of it, keeping what the
 * teacher has selected.
 *
 * @param {HTMLElement} form
 * @param {Document} page A page holding the other copy.
 */
const replaceBanks = (form, page) => {
    const select = form.querySelector('#id_otherbankselect');
    const newSelect = page.querySelector('#id_otherbankselect');
    const oldBlocks = new Map([...form.querySelectorAll(SELECTORS.bank)].map(block => [block.id, block]));
    const oldOptions = new Map([...select.options].map(option => [option.value, option]));
    const blocks = [];

    // Banks already on the form keep their own checkboxes, as they may have changed since.
    page.querySelectorAll(SELECTORS.bank).forEach(block => {
        blocks.push(oldBlocks.get(block.id) ?? document.importNode(block, true));
        oldBlocks.delete(block.id);
    });
    const options = [...newSelect.options].map(option => document.importNode(option, true));
    // So do banks with a selected category that the other copy left out.
    oldBlocks.forEach((block, id) => {
        if (block.querySelector(SELECTORS.category + ':checked')) {
            blocks.push(block);
            options.push(oldOptions.get(id.replace('qp-otherbank-', '')));
        }
    });

    const shown = newSelect.value;
    select.replaceChildren(...options);
    select.value = shown || (options[0]?.value ?? '');
    form.querySelectorAll(SELECTORS.bank).forEach(block => {
        if (!blocks.includes(block)) {
            block.remove();
        }
    });
    form.querySelector(SELECTORS.tools).closest(SELECTORS.row).after(...blocks);

    // The path stages choose from the same banks.
    form.querySelectorAll('select[name^="pathstagecategory["]').forEach(stage => {
        const newStage = page.querySelector(`select[name="${CSS.escape(stage.name)}"]`)
            ?? page.querySelector('select[name^="pathstagecategory["]');
        const chosen = stage.selectedOptions[0];
        const value = stage.value;
        const stageOptions = [...newStage.options].map(option => document.importNode(option, true));
        if (chosen && !stageOptions.some(option => option.value === value)) {
            stageOptions.push(chosen);
        }
        stage.replaceChildren(...stageOptions);
        stage.value = value;
    });

    const none = '[data-region="qp-bankcourse-none"]';
    form.querySelector(none).hidden = page.querySelector(none).hidden;
    form.dispatchEvent(new CustomEvent(BANKS_CHANGED));
};

/**
 * Show the question banks of the course chosen from the dropdown, without reloading the page.
 *
 * The form is submitted in the background with its "Show question banks" button, which
 * redisplays it without saving, and the banks are taken from the page that comes back.
 */
const setupBankCourse = () => {
    const button = document.getElementById('id_bankcourseshow');
    if (!button) {
        return;
    }
    // Only needed without JavaScript.
    button.closest(SELECTORS.row).classList.add('d-none');

    const form = button.closest('form');
    const course = document.getElementById('id_bankcourse');
    let request = null;
    course.addEventListener('change', async() => {
        const pending = new Pending('mod_qpractice/bankcourse');
        request?.abort();
        const thisRequest = request = new AbortController();
        const data = new FormData(form);
        data.append(button.name, button.value);
        course.setAttribute('aria-busy', 'true');
        form.querySelector(SELECTORS.tools).closest(SELECTORS.row).classList.add('opacity-50');
        try {
            const response = await fetch(form.action, {method: 'POST', body: data, signal: thisRequest.signal});
            const page = new DOMParser().parseFromString(await response.text(), 'text/html');
            if (!response.ok || !page.getElementById('id_otherbankselect')) {
                throw new Error('The question banks could not be loaded');
            }
            replaceBanks(form, page);
        } catch (error) {
            if (thisRequest === request) {
                // Reload the whole form instead, which also shows any error, such as being logged out.
                button.click();
            }
        }
        if (thisRequest === request) {
            course.removeAttribute('aria-busy');
            form.querySelector(SELECTORS.tools).closest(SELECTORS.row).classList.remove('opacity-50');
        }
        pending.resolve();
    });
};

export const init = () => {
    setupBankCourse();
    setupGotoCategories();
    setupOtherBanks();
    setupCategories().catch(Notification.exception);
};
