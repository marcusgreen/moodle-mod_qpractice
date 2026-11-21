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
 * Throw confetti when a student passes a category path stage.
 *
 * Based on the "realistic" effect in local_confetti.
 *
 * @module     mod_qpractice/celebrate
 * @copyright  2026 Marcus Green
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

import confetti from 'mod_qpractice/confetti/confetti';

/** Particles in the whole burst. */
const COUNT = 200;

/**
 * Fire one part of the burst.
 *
 * @param {number} particleRatio Share of COUNT to fire.
 * @param {object} opts canvas-confetti options for this part.
 */
const fire = (particleRatio, opts) => {
    confetti({
        origin: {y: 0.7},
        // Above the navbar and sticky footer.
        zIndex: 2000,
        // Nothing is shown to people who have asked their system for reduced motion.
        disableForReducedMotion: true,
        ...opts,
        particleCount: Math.floor(COUNT * particleRatio),
    });
};

/**
 * Throw one burst of confetti.
 */
export const init = () => {
    fire(0.25, {spread: 26, startVelocity: 55});
    fire(0.2, {spread: 60});
    fire(0.35, {spread: 100, decay: 0.91, scalar: 0.8});
    fire(0.1, {spread: 120, startVelocity: 25, decay: 0.92, scalar: 1.2});
    fire(0.1, {spread: 120, startVelocity: 45});
};
