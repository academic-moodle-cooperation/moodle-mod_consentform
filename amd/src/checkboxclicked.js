// This file is part of Moodle - http://moodle.org/.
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
// along with Moodle. If not, see <http://www.gnu.org/licenses/>.

/**
 * Keep the dependency checkboxes and row colours in sync while saving changes.
 *
 * @package
 * @subpackage mod_consentform
 * @author     Thomas Niedermaier
 * @copyright  2019, Academic Moodle Cooperation {@link http://www.academic-moodle-cooperation.org}
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @module     mod_consentform/checkboxclicked
 */

import Config from 'core/config';
import {exception as showException} from 'core/notification';

/**
 * Initialise the dependency controls.
 *
 * @param {object} config Dependency control configuration
 * @param {number} config.cmid Consentform course module ID
 */
export const init = ({cmid}) => {
    const table = document.querySelector('#consentform_activitytable');
    const checkboxes = Array.from(table.querySelectorAll('.selectcoursemodule'));
    const saved = new Map(checkboxes.map(checkbox => [checkbox, checkbox.checked]));
    const pending = new Map();
    let saving = false;

    const display = (checkbox, selected) => {
        checkbox.checked = selected;
        checkbox.closest('tr').dataset.consentformSelected = selected;
    };

    const savePending = async() => {
        if (saving) {
            return;
        }

        saving = true;
        table.setAttribute('aria-busy', 'true');
        try {
            while (pending.size) {
                const batch = new Map(pending);
                pending.clear();
                const changes = Object.fromEntries(Array.from(batch, ([checkbox, selected]) => [checkbox.value, selected]));

                try {
                    const response = await fetch(`${Config.wwwroot}/mod/consentform/setcontrol.php`, {
                        method: 'POST',
                        body: new URLSearchParams({cmid, sesskey: Config.sesskey, changes: JSON.stringify(changes)}),
                    });
                    const result = await response.json();
                    if (!response.ok || !result.states) {
                        throw new Error(result.message || result.error || response.statusText);
                    }
                    for (const checkbox of batch.keys()) {
                        saved.set(checkbox, result.states[checkbox.value]);
                    }
                } catch (error) {
                    showException(error);
                }
                for (const checkbox of batch.keys()) {
                    if (!pending.has(checkbox)) {
                        display(checkbox, saved.get(checkbox));
                    }
                }
            }
        } finally {
            saving = false;
            table.removeAttribute('aria-busy');
        }
    };

    for (const checkbox of checkboxes) {
        display(checkbox, checkbox.checked);
        checkbox.addEventListener('change', () => {
            display(checkbox, checkbox.checked);
            pending.set(checkbox, checkbox.checked);
            savePending();
        });
    }

    table.addEventListener('click', event => {
        const link = event.target.closest('.co_all, .co_none, .co_section_all, .co_section_none');
        if (!link) {
            return;
        }

        event.preventDefault();
        const section = Array.from(link.classList).find(name => name.startsWith('section'));
        const selected = link.matches('.co_all, .co_section_all');
        for (const checkbox of checkboxes) {
            if (checkbox.disabled || checkbox.checked === selected || (section && !checkbox.classList.contains(section))) {
                continue;
            }

            display(checkbox, selected);
            pending.set(checkbox, selected);
        }
        if (pending.size) {
            savePending();
        }
    });
    table.style.visibility = 'visible';
};
