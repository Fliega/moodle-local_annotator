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

namespace local_annotator\local\policy;

/**
 * Immutable result of the four tier policy cascade for one user in one context.
 *
 * Everything the front end is allowed to do is derived from this object, and every
 * external function asks it again on the server side. The browser copy is only a
 * hint for rendering, never a source of truth.
 *
 * @package    local_annotator
 * @copyright  2026 Fliega {@link https://github.com/Fliega}
 * @author     Fliega
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class effective_policy {
    /**
     * Constructor.
     *
     * @param string $mode One of policy_resolver::MODE_DISABLED, MODE_PERSONAL or MODE_COLLAB.
     * @param int $contextid Context the policy was resolved for.
     * @param int $courseid
     * @param int $cmid 0 on the course page.
     * @param bool $blindfirst Classmates' notes stay hidden until the user shared one.
     * @param bool $premoderation New shared notes wait for approval.
     * @param bool $crossgroup Separate groups may see each other.
     * @param bool $boardopen Students may arrange the synthesis board.
     * @param bool $locked A teacher froze the collaborative layer.
     * @param bool $notstarted The collaborative time window has not opened yet.
     * @param bool $expired The collaborative time window has closed.
     * @param int $timestart
     * @param int $timeend
     * @param bool[] $caps Capability flags of the user.
     */
    public function __construct(
        /** @var string One of the MODE constants of the policy resolver. */
        public readonly string $mode,
        /** @var int Context the policy was resolved for. */
        public readonly int $contextid,
        /** @var int Course. */
        public readonly int $courseid,
        /** @var int Course module, 0 on the course page. */
        public readonly int $cmid,
        /** @var bool Classmates' notes stay hidden until the user shared one. */
        public readonly bool $blindfirst,
        /** @var bool New shared notes wait for approval. */
        public readonly bool $premoderation,
        /** @var bool Separate groups may see each other. */
        public readonly bool $crossgroup,
        /** @var bool Students may arrange the synthesis board. */
        public readonly bool $boardopen,
        /** @var bool A teacher froze the collaborative layer. */
        public readonly bool $locked,
        /** @var bool The collaborative time window has not opened yet. */
        public readonly bool $notstarted,
        /** @var bool The collaborative time window has closed. */
        public readonly bool $expired,
        /** @var int Start of the collaborative time window. */
        public readonly int $timestart,
        /** @var int End of the collaborative time window. */
        public readonly int $timeend,
        /** @var bool[] Capability flags of the user. */
        private readonly array $caps,
    ) {
    }

    /**
     * Whether the layer is shown at all.
     *
     * @return bool
     */
    public function is_enabled(): bool {
        return $this->mode !== policy_resolver::MODE_DISABLED;
    }

    /**
     * Whether the shared layer exists in this context (it may still be read only).
     *
     * @return bool
     */
    public function is_collaborative(): bool {
        return $this->mode === policy_resolver::MODE_COLLAB && !$this->notstarted;
    }

    /**
     * Whether new shared content (notes, replies, reactions) is accepted right now.
     *
     * @return bool
     */
    public function is_writable(): bool {
        return $this->is_collaborative() && !$this->locked && !$this->expired;
    }

    /**
     * Reads a capability flag.
     *
     * @param string $name Short name, e.g. 'share'.
     * @return bool
     */
    public function has(string $name): bool {
        return !empty($this->caps[$name]);
    }

    /**
     * Whether the user may create personal highlights.
     *
     * @return bool
     */
    public function can_highlight(): bool {
        return $this->is_enabled() && $this->has('highlight');
    }

    /**
     * Whether the user may share notes with the class right now.
     *
     * @return bool
     */
    public function can_share(): bool {
        return $this->is_writable() && $this->has('share');
    }

    /**
     * Whether the user may reply and react right now.
     *
     * @return bool
     */
    public function can_reply(): bool {
        return $this->is_writable() && $this->has('reply');
    }

    /**
     * Whether the user may post teacher prompts and curate tours and the board.
     *
     * @return bool
     */
    public function can_create_prompts(): bool {
        return $this->is_collaborative() && $this->has('createprompts');
    }

    /**
     * Teaching notes are a staff tool and work in personal mode as well.
     *
     * @return bool
     */
    public function can_teachernotes(): bool {
        return $this->is_enabled() && $this->has('teachernotes');
    }

    /**
     * Whether the user may moderate the shared layer.
     *
     * @return bool
     */
    public function can_moderate(): bool {
        return $this->is_collaborative() && $this->has('moderate');
    }

    /**
     * Whether the user may see the anonymous heatmap.
     *
     * @return bool
     */
    public function can_view_heatmap(): bool {
        return $this->is_enabled() && $this->has('viewheatmap');
    }

    /**
     * Whether the user may export study material.
     *
     * @return bool
     */
    public function can_export(): bool {
        return $this->is_enabled() && $this->has('export');
    }

    /**
     * Whether the user may change course and activity policies.
     *
     * @return bool
     */
    public function can_manage(): bool {
        return $this->has('manage');
    }

    /**
     * Payload for the browser. Mirrors the server decisions so the UI hides what the
     * server would reject anyway.
     *
     * @return array<string, mixed>
     */
    public function to_array(): array {
        return [
            'mode' => $this->mode,
            'collaborative' => $this->is_collaborative(),
            'readonly' => $this->is_collaborative() && !$this->is_writable(),
            'locked' => $this->locked,
            'expired' => $this->expired,
            'notstarted' => $this->notstarted,
            'timestart' => $this->timestart,
            'timeend' => $this->timeend,
            'blindfirst' => $this->blindfirst,
            'premoderation' => $this->premoderation,
            'canhighlight' => $this->can_highlight(),
            'canshare' => $this->can_share(),
            'canreply' => $this->can_reply(),
            'canprompt' => $this->can_create_prompts(),
            'canteachernotes' => $this->can_teachernotes(),
            'canmoderate' => $this->can_moderate(),
            'canheatmap' => $this->can_view_heatmap(),
            'canexport' => $this->can_export(),
            'canmanage' => $this->can_manage(),
        ];
    }
}
