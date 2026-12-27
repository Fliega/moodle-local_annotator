<?php
// This file is part of Moodle - https://moodle.org/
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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the reading layer.
 *
 * @package    local_annotator
 * @category   test
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_annotator extends behat_base {
    /**
     * Ends the session of a person while a page is open in the browser.
     *
     * @Given the session of :username ends for the reading layer
     * @param string $username
     */
    public function the_session_ends(string $username): void {
        \core\session\manager::destroy_user_sessions($this->get_user_id_by_identifier($username));
    }

    /**
     * Saves with an ended session, waits for the message about it and closes the message.
     *
     * One step, because the browser tests stop at an open error message after each step.
     *
     * @When I press :button in the reading layer and close the message about the ended session
     * @param string $button
     */
    public function i_press_and_close_the_message(string $button): void {
        $xpath = json_encode($this->find('button', $button)->getXpath());
        $this->execute_script("document.evaluate($xpath, document, null, 9, null).singleNodeValue.click();");
        $text = '';
        for ($i = 0; $i < 100 && $text === ''; $i++) {
            usleep(100000);
            $text = (string)$this->evaluate_script("(() => {
                const message = document.querySelector('.moodle-exception-message');
                const text = message ? message.textContent.trim() : '';
                if (text) {
                    message.closest('.moodle-dialogue-base').querySelector('.closebutton').click();
                    message.closest('.moodle-dialogue-base').remove();
                }
                return text;
            })()");
        }
        if (strpos($text, 'Web service is not available') === false) {
            throw new ExpectationException("Another message: '$text'", $this->getSession());
        }
    }

    /**
     * Saves the open note and begins to edit another one before the server has answered.
     *
     * @When I save the note and write :text in the note :quote before the reading layer has the reply
     * @param string $text Text of the new note.
     * @param string $quote Text of the card to edit.
     */
    public function i_save_and_edit_another(string $text, string $quote): void {
        $text = json_encode($text);
        $quote = json_encode($quote);
        $this->execute_script("(() => {
            const original = window.fetch;
            window.fetch = async(...args) => {
                await new Promise((resolve) => setTimeout(resolve, 3000));
                return original(...args);
            };
            const drawer = document.querySelector('#lannot-drawer');
            const form = drawer.querySelector('[data-region=\"composerform\"]');
            form.requestSubmit();
            [...drawer.querySelectorAll('.lannot-card')].find((card) => card.textContent.includes($quote))
                .querySelector('[data-action=\"edit\"]').click();
            const wait = setInterval(() => {
                const next = drawer.querySelector('[data-region=\"composerform\"]');
                if (next && next !== form) {
                    clearInterval(wait);
                    next.querySelector('[data-region=\"note\"]').value = $text;
                }
            }, 50);
        })()");
        $this->getSession()->wait(5000, 'false');
    }

    /**
     * Clicks twice without waiting for the reply of the server.
     *
     * @When I click twice on :button in the reading layer
     * @param string $button
     */
    public function i_click_twice(string $button): void {
        $xpath = json_encode($this->find('button', $button)->getXpath());
        $this->execute_script("const button = document.evaluate($xpath, document, null, 9, null).singleNodeValue;"
            . 'button.click(); button.click();');
    }

    /**
     * Selects a text of the page and clicks twice on the first colour without waiting for the server.
     *
     * @When I select :text and click twice on a colour in the reading layer
     * @param string $text
     */
    public function i_select_and_click_twice(string $text): void {
        $text = json_encode($text);
        $this->execute_script("(() => {
            const walker = document.createTreeWalker(document.querySelector('#region-main'), NodeFilter.SHOW_TEXT);
            while (walker.nextNode()) {
                const start = walker.currentNode.nodeValue.indexOf($text);
                if (start >= 0) {
                    const range = document.createRange();
                    range.setStart(walker.currentNode, start);
                    range.setEnd(walker.currentNode, start + $text.length);
                    getSelection().removeAllRanges();
                    getSelection().addRange(range);
                    walker.currentNode.parentElement.dispatchEvent(new MouseEvent('mouseup', {bubbles: true}));
                    return;
                }
            }
        })()");
        $colour = $this->find('css', '[data-action="color"]');
        $this->spin(fn() => $colour->isVisible());
        $xpath = json_encode($colour->getXpath());
        $this->execute_script("const colour = document.evaluate($xpath, document, null, 9, null).singleNodeValue;"
            . 'colour.click(); colour.click();');
        $this->wait_for_pending_js();
    }

    /**
     * Counts the stored notes or replies.
     *
     * @Then /^the reading layer should have (?P<count_number>\d+) (?P<type_string>note|reply)$/
     * @param int $count
     * @param string $type
     */
    public function the_reading_layer_should_have(int $count, string $type): void {
        global $DB;
        $found = $DB->count_records($type === 'note' ? 'local_annotator_items' : 'local_annotator_replies');
        if ($found !== $count) {
            throw new ExpectationException("Found $found of $type, not $count.", $this->getSession());
        }
    }

    /**
     * Checks that the button of the Margin Studio lies behind an open drawer of Moodle or its shade.
     *
     * @Then the button of the Margin Studio should be covered
     */
    public function the_button_should_be_covered(): void {
        $this->spin(
            fn() => $this->evaluate_script("(() => {
                const button = document.querySelector('.lannot-launcher');
                const box = button.getBoundingClientRect();
                return box.width > 0
                    && !button.contains(document.elementFromPoint((box.left + box.right) / 2, (box.top + box.bottom) / 2));
            })()"),
            false,
            behat_base::get_timeout(),
            new ExpectationException('The button lies on the open drawer', $this->getSession())
        );
    }
}
