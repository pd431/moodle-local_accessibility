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

/**
 * Behat steps for local_accessibility.
 *
 * @package    local_accessibility
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

// NOTE: no MOODLE_INTERNAL test here, this file may be required by behat before including /config.php.
require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

use Behat\Mink\Exception\ExpectationException;

/**
 * Steps for the accessibility panel.
 *
 * @package    local_accessibility
 * @category   test
 * @copyright  2026 Adam Jenkins <adam@wisecat.net>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_local_accessibility extends behat_base {
    /**
     * Check an attribute on <html>, waiting for it while the page settles (a profile or swatch saves, then reloads).
     *
     * @Then /^the page root should have attribute "(?P<attr>[^"]*)" with value "(?P<value>[^"]*)"$/
     * @param string $attr
     * @param string $value
     */
    public function the_page_root_should_have_attribute(string $attr, string $value): void {
        $this->spin(function () use ($attr, $value) {
            $actual = $this->getSession()->getPage()->find('css', 'html')->getAttribute($attr);
            if ($actual !== $value) {
                throw new ExpectationException(
                    "Expected $attr=\"$value\" on html, got " . var_export($actual, true),
                    $this->getSession()
                );
            }
            return true;
        });
    }

    /**
     * Check an attribute is absent on <html>.
     *
     * @Then /^the page root should not have attribute "(?P<attr>[^"]*)"$/
     * @param string $attr
     */
    public function the_page_root_should_not_have_attribute(string $attr): void {
        if ($this->getSession()->getPage()->find('css', 'html')->hasAttribute($attr)) {
            throw new ExpectationException("Unexpected $attr on html", $this->getSession());
        }
    }

    /**
     * Press Alt+A, dispatched with key 'a' (the shortcut's primary match).
     *
     * @When I press the accessibility shortcut
     */
    public function i_press_the_accessibility_shortcut(): void {
        $this->execute_script(
            "document.dispatchEvent(new KeyboardEvent('keydown', {key: 'a', code: 'KeyA', altKey: true, bubbles: true}));"
        );
    }

    /**
     * Set a colour input in the colour editor and fire input and change, as a picker does.
     *
     * In Chrome under Behat, the core field step left the editor's ratio unchanged (no input event reached it).
     *
     * @When /^I set the colour field "(?P<name>[^"]*)" to "(?P<hex>#[0-9a-fA-F]{6})"$/
     * @param string $name the visible label, for example "Background"
     * @param string $hex
     */
    public function i_set_the_colour_field_to(string $name, string $hex): void {
        $script = 'return (function(name, hex) {
            const labels = [...document.querySelectorAll("#local-accessibility-panel .la-editor label")];
            const label = labels.find((l) => l.textContent.trim() === name);
            const input = label ? label.querySelector("input[type=color]") : null;
            if (!input) {
                return false;
            }
            input.value = hex;
            input.dispatchEvent(new Event("input", {bubbles: true}));
            input.dispatchEvent(new Event("change", {bubbles: true}));
            return input.value === hex.toLowerCase();
        })(' . json_encode($name) . ', ' . json_encode($hex) . ');';
        if (!$this->evaluate_script($script)) {
            throw new ExpectationException("Colour field \"$name\" not found or not set to $hex", $this->getSession());
        }
    }

    /**
     * Type into a numeric setting's stepper field, replacing its text, and press Enter, as a keyboard user does.
     *
     * @When /^I type "(?P<text>[^"]*)" in the "(?P<feature>[a-z]+)" stepper and press enter$/
     * @param string $text ASCII text to type
     * @param string $feature the feature id, for example "letterspacing"
     */
    public function i_type_in_the_stepper(string $text, string $feature): void {
        $id = 'la-field-' . $feature;
        $this->find('css', '#' . $id)->click();
        $script = 'return (function(el) { if (!el) { return false; } el.focus(); el.select(); '
            . 'return document.activeElement === el; })(document.getElementById(' . json_encode($id) . '));';
        if (!$this->evaluate_script($script)) {
            throw new ExpectationException("Stepper field #$id not found or not focusable", $this->getSession());
        }
        behat_base::type_keys($this->getSession(), array_merge(str_split($text), [behat_keys::ENTER]));
    }

    /**
     * Check the text in a numeric setting's stepper field (its value property, which typing changes).
     *
     * @Then /^the "(?P<feature>[a-z]+)" stepper field should show "(?P<text>[^"]*)"$/
     * @param string $feature
     * @param string $text
     */
    public function the_stepper_field_should_show(string $feature, string $text): void {
        $this->spin(function () use ($feature, $text) {
            $actual = $this->evaluate_script('return (document.getElementById(' . json_encode('la-field-' . $feature)
                . ') || {}).value;');
            if ($actual !== $text) {
                throw new ExpectationException("Expected the $feature stepper to show \"$text\", got "
                    . var_export($actual, true), $this->getSession());
            }
            return true;
        });
    }

    /**
     * Press Escape on the focused element inside the accessibility dialog.
     *
     * In Chrome under Behat, the core Escape step did not close the colour editor while its colour field had focus
     * (the editor stayed open), so this dispatches the keydown on the focused element, as a browser would.
     *
     * @When I press escape in the accessibility dialog
     */
    public function i_press_escape_in_the_accessibility_dialog(): void {
        $script = 'return (function() {
            const el = document.activeElement;
            if (!el || !el.closest("#local-accessibility-panel")) {
                return false;
            }
            el.dispatchEvent(new KeyboardEvent("keydown", {key: "Escape", code: "Escape", bubbles: true, cancelable: true}));
            return true;
        })();';
        if (!$this->evaluate_script($script)) {
            throw new ExpectationException('Focus is not inside the accessibility dialog', $this->getSession());
        }
    }

    /**
     * Make the page see no on-device voice, as in a browser without local speech, then tell it the voice list changed.
     *
     * Headless browsers differ in the voices they report, so the page's own list is replaced rather than relied on.
     *
     * @Given the browser has no on-device voices
     */
    public function the_browser_has_no_on_device_voices(): void {
        $this->execute_script('if ("speechSynthesis" in window) {
            window.speechSynthesis.getVoices = () => [];
            window.speechSynthesis.dispatchEvent(new Event("voiceschanged"));
        }');
    }

    /**
     * Check that each content image's alt text reaches assistive technology exactly once.
     *
     * It reaches it from the image itself while the image is shown, or from the plugin's replacement text while Images
     * hides it. An element counts when no ancestor is aria-hidden and it is rendered: display:none and visibility:hidden
     * both take an element out of the accessibility tree.
     *
     * @Then the alt text of each content image should reach assistive technology exactly once
     */
    public function the_alt_text_should_reach_assistive_technology_once(): void {
        $script = 'return (function() {
            const exposed = (el) => !el.closest("[aria-hidden=\'true\']") && el.checkVisibility({visibilityProperty: true});
            const imgs = [...document.querySelectorAll("#region-main img")].filter((i) => i.alt);
            if (!imgs.length) {
                return "No content image with alt text on this page";
            }
            for (const img of imgs) {
                const next = img.nextElementSibling;
                const alt = next && next.classList.contains("la-alt") && next.textContent === img.alt ? next : null;
                const count = (exposed(img) ? 1 : 0) + (alt && exposed(alt) ? 1 : 0);
                if (count !== 1) {
                    return "\"" + img.alt + "\" reaches assistive technology " + count + " times";
                }
            }
            return "";
        })();';
        $error = $this->evaluate_script($script);
        if ($error !== '') {
            throw new ExpectationException($error, $this->getSession());
        }
    }

    /** @var bool whether this scenario switched on forced-colours emulation */
    private bool $forcedcolours = false;

    /** @var bool whether this scenario switched on screen-size emulation */
    private bool $screenemulated = false;

    /**
     * Colour helpers shared by the style steps: parse a computed colour, find the colour behind an element and
     * compute the WCAG contrast ratio.
     *
     * @return string JavaScript declaring parse(), behind() and ratio()
     */
    private function colour_helpers(): string {
        return 'const parse = (c) => {
                const m = String(c).match(/rgba?\(([^)]+)\)/);
                if (!m) {
                    return null;
                }
                const p = m[1].split(/[\s,\/]+/).filter((v) => v !== "").map(Number);
                return [p[0], p[1], p[2], p.length > 3 ? p[3] : 1];
            };
            // Bootstrap 5 paints striped, hovered, active and coloured table cells with an inset box-shadow of 9999px
            // over the cell, not with a background colour: a shadow at least half the size of the element is a fill.
            const fills = (e) => {
                const out = [];
                const r = e.getBoundingClientRect();
                const half = Math.min(r.width, r.height) / 2;
                const parts = String(getComputedStyle(e).boxShadow).split(/,(?![^(]*\))/);
                for (const part of parts) {
                    if (!/inset/.test(part) || half <= 0) {
                        continue;
                    }
                    const c = parse(part);
                    const sizes = part.replace(/rgba?\([^)]*\)/, "").match(/-?[0-9.]+px/g) || [];
                    const spread = sizes.length > 3 ? Math.abs(parseFloat(sizes[3])) : 0;
                    if (c && c[3] > 0 && spread >= half) {
                        out.push(c);
                    }
                }
                return out.reverse();
            };
            const behind = (el) => {
                const layers = [];
                for (let e = el; e; e = e.parentElement) {
                    layers.push(...fills(e));
                    const c = parse(getComputedStyle(e).backgroundColor);
                    if (c && c[3] > 0) {
                        layers.push(c);
                    }
                    if (layers.length && layers[layers.length - 1][3] >= 1) {
                        break;
                    }
                }
                let out = [255, 255, 255];
                for (let i = layers.length - 1; i >= 0; i--) {
                    const a = layers[i][3];
                    out = out.map((v, k) => layers[i][k] * a + v * (1 - a));
                }
                return out;
            };
            const lum = (rgb) => {
                const f = (v) => {
                    v /= 255;
                    return v <= 0.03928 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
                };
                return 0.2126 * f(rgb[0]) + 0.7152 * f(rgb[1]) + 0.0722 * f(rgb[2]);
            };
            const ratio = (a, b) => {
                const x = lum(a);
                const y = lum(b);
                return (Math.max(x, y) + 0.05) / (Math.min(x, y) + 0.05);
            };
            const over = (c, back) => c.slice(0, 3).map((v, k) => v * c[3] + back[k] * (1 - c[3]));';
    }

    /**
     * Run a script that returns "" on success or an error message, and fail with that message.
     *
     * @param string $body JavaScript statements; the colour helpers are in scope
     */
    private function check_script(string $body): void {
        $error = $this->evaluate_script('return (function() {' . $this->colour_helpers() . $body . '})();');
        if ($error !== '') {
            throw new ExpectationException((string) $error, $this->getSession());
        }
    }

    /**
     * Check a computed style property of an element, or of its pseudo-element (selector ending ::before or ::after).
     *
     * @Then /^the computed "(?P<property>[^"]*)" of "(?P<css>[^"]*)" should (?P<not>not )?be "(?P<value>[^"]*)"$/
     * @param string $property
     * @param string $css
     * @param string $not "not " to check that the value differs
     * @param string $value
     */
    public function the_computed_style_should_be(string $property, string $css, string $not, string $value): void {
        $this->check_script('const parts = ' . json_encode($css) . '.split("::");
            const el = document.querySelector(parts[0]);
            if (!el) {
                return "No element matches " + parts[0];
            }
            const actual = getComputedStyle(el, parts[1] ? "::" + parts[1] : null).getPropertyValue(' . json_encode($property) . ');
            const same = actual === ' . json_encode($value) . ';
            if (same === ' . ($not ? 'false' : 'true') . ') {
                return "";
            }
            // Say where the element sits, so a miss on another Moodle version shows which ancestor differs.
            const chain = [];
            for (let n = el; n && n !== document.body; n = n.parentElement) {
                const s = getComputedStyle(n);
                const classes = typeof n.className === "string" ? n.className.trim().split(/\\s+/).slice(0, 3) : [];
                const role = n.getAttribute("role");
                chain.push(n.tagName.toLowerCase() + (n.id ? "#" + n.id : "") + (classes.length ? "." + classes.join(".") : "")
                    + (role ? "[role=" + role + "]" : "") + " {--la-anchor:" + s.getPropertyValue("--la-anchor").trim() + "}");
            }
            return ' . json_encode("$property of $css: ") . ' + actual + " | " + chain.join(" < ");');
    }

    /**
     * Check that a computed style contains a value, for a property whose full value differs between Moodle versions.
     *
     * @Then /^the computed "(?P<property>[^"]*)" of "(?P<css>[^"]*)" should contain "(?P<value>[^"]*)"$/
     * @param string $property
     * @param string $css
     * @param string $value
     */
    public function the_computed_style_should_contain(string $property, string $css, string $value): void {
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const actual = getComputedStyle(el).getPropertyValue(' . json_encode($property) . ');
            return actual.includes(' . json_encode($value) . ') ? "" : ' . json_encode("$property of $css: ") . ' + actual;');
    }

    /**
     * Check an element's computed line height against its own font size, to within half a pixel.
     *
     * @Then /^the computed line height of "(?P<css>[^"]*)" should be (?P<factor>[0-9.]+) times its font size$/
     * @param string $css
     * @param string $factor
     */
    public function the_line_height_should_be_times_font_size(string $css, string $factor): void {
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const s = getComputedStyle(el);
            const want = parseFloat(s.fontSize) * ' . (float) $factor . ';
            return Math.abs(parseFloat(s.lineHeight) - want) <= 0.5 ? "" : "line-height " + s.lineHeight +
                ", expected about " + want + "px (font-size " + s.fontSize + ")";');
    }

    /**
     * Compare one computed style property of two elements.
     *
     * @Then /^the computed "(?P<property>[^"]*)" of "(?P<css>[^"]*)" should differ from that of "(?P<other>[^"]*)"$/
     * @param string $property
     * @param string $css
     * @param string $other
     */
    public function the_computed_style_should_differ(string $property, string $css, string $other): void {
        $this->check_script('const a = document.querySelector(' . json_encode($css) . ');
            const b = document.querySelector(' . json_encode($other) . ');
            if (!a || !b) {
                return "Missing element: " + (a ? ' . json_encode($other) . ' : ' . json_encode($css) . ');
            }
            const p = ' . json_encode($property) . ';
            const va = getComputedStyle(a).getPropertyValue(p);
            const vb = getComputedStyle(b).getPropertyValue(p);
            return va === vb ? "Both have " + p + ": " + va : "";');
    }

    /**
     * Check that two elements have the same computed value of one property.
     *
     * @Then /^the computed "(?P<property>[^"]*)" of "(?P<css>[^"]*)" should match that of "(?P<other>[^"]*)"$/
     * @param string $property
     * @param string $css
     * @param string $other
     */
    public function the_computed_style_should_match(string $property, string $css, string $other): void {
        $this->check_script('const a = document.querySelector(' . json_encode($css) . ');
            const b = document.querySelector(' . json_encode($other) . ');
            if (!a || !b) {
                return "Missing element: " + (a ? ' . json_encode($other) . ' : ' . json_encode($css) . ');
            }
            const p = ' . json_encode($property) . ';
            const va = getComputedStyle(a).getPropertyValue(p);
            const vb = getComputedStyle(b).getPropertyValue(p);
            return va === vb ? "" : p + ": " + va + " against " + vb;');
    }

    /**
     * Check that a checked box or radio is distinguishable from an unchecked one. A natively drawn control (Bootstrap 4,
     * Moodle 4.5) shows its own check mark; a restyled one (appearance: none, Bootstrap 5) must differ in background.
     *
     * @Then /^the checked control "(?P<css>[^"]*)" should look different from the unchecked "(?P<other>[^"]*)"$/
     * @param string $css
     * @param string $other
     */
    public function the_checked_control_should_look_different(string $css, string $other): void {
        $this->check_script('const a = document.querySelector(' . json_encode($css) . ');
            const b = document.querySelector(' . json_encode($other) . ');
            if (!a || !b) {
                return "Missing element: " + (a ? ' . json_encode($other) . ' : ' . json_encode($css) . ');
            }
            if (!a.checked || b.checked) {
                return "Expected the first control checked and the second unchecked";
            }
            const cs = getComputedStyle(a);
            if ((cs.appearance || cs.webkitAppearance) !== "none") {
                return "";
            }
            const va = cs.backgroundColor + " " + cs.backgroundImage;
            const vb = getComputedStyle(b).backgroundColor + " " + getComputedStyle(b).backgroundImage;
            return va === vb ? "Restyled control: checked and unchecked both have background " + va : "";');
    }

    /**
     * Where core colours a success, warning or danger table row (Bootstrap 4, Moodle 4.5, whose root defines
     * --breakpoint-xs), the row must look different from a plain one; where it does not (Moodle 5), the row must carry
     * no status edge either.
     *
     * @Then /^the "(?P<css>[^"]*)" element should look different from the "(?P<other>[^"]*)" element if core colours table rows$/
     * @param string $css
     * @param string $other
     */
    public function the_element_should_look_different_if_core_colours_rows(string $css, string $other): void {
        $bootstrap4 = $this->evaluate_script('return getComputedStyle(document.documentElement)' .
            '.getPropertyValue("--breakpoint-xs").trim() !== "";');
        if ($bootstrap4) {
            $this->the_element_should_look_different_from($css, '', $other);
            return;
        }
        $this->check_script('const a = document.querySelector(' . json_encode($css) . ');
            if (!a) {
                return "Missing element: " + ' . json_encode($css) . ';
            }
            const s = getComputedStyle(a).boxShadow;
            return s === "none" || !/[1-9][0-9.]*px inset/.test(s.replace(/0px 0px 0px /g, "")) ? "" :
                "A status edge where core shows no colour: " + s;');
    }

    /**
     * The first element sits the given number of pixels above the second, on its vertical centre line (1px tolerance).
     *
     * @Then /^the "(?P<upper>[^"]*)" element should sit (?P<px>\d+)px above the "(?P<lower>[^"]*)" element on its centre line$/
     * @param string $upper
     * @param string $px
     * @param string $lower
     */
    public function the_element_should_sit_above(string $upper, string $px, string $lower): void {
        $this->check_script('const u = document.querySelector(' . json_encode($upper) . ');
            const l = document.querySelector(' . json_encode($lower) . ');
            if (!u || !l) {
                return "Missing element";
            }
            const a = u.getBoundingClientRect(), b = l.getBoundingClientRect();
            const dy = b.top - a.bottom, dx = (a.left + a.width / 2) - (b.left + b.width / 2);
            return Math.abs(dy - ' . (int) $px . ') <= 1 && Math.abs(dx) <= 1 ? "" :
                "gap " + dy + "px (want ' . (int) $px . '), centre offset " + dx + "px";');
    }

    /**
     * The panel opens beside the launcher: its inline-end edge the given pixels from the launcher's inline-start edge,
     * bottoms level, inside the viewport (1px tolerance).
     *
     * @Then /^the accessibility panel should open (?P<px>\d+)px beside the launcher$/
     * @param string $px
     */
    public function the_panel_should_open_beside_the_launcher(string $px): void {
        $this->check_script('const l = document.querySelector(".local-accessibility-launcher").getBoundingClientRect();
            const p = document.getElementById("local-accessibility-panel").getBoundingClientRect();
            const ltr = document.documentElement.dir !== "rtl";
            const gap = ltr ? l.left - p.right : p.left - l.right;
            const inside = p.left >= 0 && p.top >= 0 && p.right <= document.documentElement.clientWidth && p.bottom <= innerHeight;
            return Math.abs(gap - ' . (int) $px . ') <= 1 && Math.abs(p.bottom - l.bottom) <= 1 && inside ? "" :
                "gap " + gap + "px (want ' . (int) $px . '), bottoms " + (p.bottom - l.bottom) + "px apart, inside " + inside;');
    }

    /**
     * Check that two elements look different, by the rule the contrast harness uses (distinct_score.js, D1): at least
     * one of these holds.
     *  - Their backgrounds differ by 3:1 or more.
     *  - Their text colours differ by 3:1 or more, when both carry text. An element with no text that holds an icon
     *    counts the icon's ink (an SVG's fill, a font icon's colour) as its text colour.
     *  - One has an edge the other lacks, 3:1 from its own background: a border side or an inset shadow against the
     *    element's background; an outline or an outer shadow ring against the background around it. An edge drawn in
     *    another style (solid, dotted, dashed, double), at another weight (under 1.5px against 1.5px or more) or, for a
     *    shadow, in another shape counts as a different edge.
     *  - An underline differs, in presence or in style.
     *  - A mark that is not colour differs: underline, weight (600+ against less), italic, opacity 0.7 or less against
     *    more, a ::before or ::after, an icon, a background image, or a native checkbox or radio's checked drawing.
     * Hue alone never counts: a colour scheme is chosen to remove it.
     *
     * @Then /^the "(?P<css>[^"]*)" element should (?P<not>not )?look different from the "(?P<other>[^"]*)" element$/
     * @param string $css
     * @param string $not "not " to check that the two look the same by that rule
     * @param string $other
     */
    public function the_element_should_look_different_from(string $css, string $not, string $other): void {
        $this->check_script($this->look_helpers() . 'const a = document.querySelector(' . json_encode($css) . ');
            const b = document.querySelector(' . json_encode($other) . ');
            if (!a || !b) {
                return "Missing element: " + (a ? ' . json_encode($other) . ' : ' . json_encode($css) . ');
            }
            const how = differences(look(a), look(b));
            const want = ' . json_encode($not === '') . ';
            if (want) {
                return how.length ? "" : "They look the same: " + JSON.stringify(look(a)) + " and " + JSON.stringify(look(b));
            }
            return how.length ? "They look different: " + how.join("; ") : "";');
    }

    /**
     * Check that two elements' text colours, or their status marks (the dot before them, the first shadow or the
     * leading border), differ in hue and
     * lightness by a CIE76 Delta E of 15 or more. This is not
     * the look-different rule: it records a state Moodle and the plugin tell apart by colour alone (status text against
     * plain text, one status against another), which is accepted for status colours. The look-different step still
     * fails such a pair.
     *
     * @Then /^the "(?P<css>[^"]*)" element should differ in hue from the "(?P<other>[^"]*)" element$/
     * @param string $css
     * @param string $other
     */
    public function the_element_should_differ_in_hue_from(string $css, string $other): void {
        $this->check_script('const a = document.querySelector(' . json_encode($css) . ');
            const b = document.querySelector(' . json_encode($other) . ');
            if (!a || !b) {
                return "Missing element: " + (a ? ' . json_encode($other) . ' : ' . json_encode($css) . ');
            }
            const lab = (rgb) => {
                const f = (v) => {
                    v /= 255;
                    return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
                };
                const [r, g, bl] = rgb.map(f);
                const x = (r * 0.4124 + g * 0.3576 + bl * 0.1805) / 0.95047;
                const y = r * 0.2126 + g * 0.7152 + bl * 0.0722;
                const z = (r * 0.0193 + g * 0.1192 + bl * 0.9505) / 1.08883;
                const t = (v) => v > 0.008856 ? Math.cbrt(v) : 7.787 * v + 16 / 116;
                return [116 * t(y) - 16, 500 * (t(x) - t(y)), 200 * (t(y) - t(z))];
            };
            const ink = (el) => over(parse(getComputedStyle(el).color), behind(el));
            // A status mark: the colour of the dot before it, else of the first shadow, else of the leading border.
            const mark = (el) => {
                const s = getComputedStyle(el);
                const dot = getComputedStyle(el, "::before");
                const c = (dot.content === "\"\"" && dot.display !== "none" ? parse(dot.backgroundColor) : null) ||
                    parse(s.boxShadow) ||
                    (parseFloat(s.borderInlineStartWidth) > 0 ? parse(s.borderInlineStartColor) : null);
                return c ? over(c, behind(el)) : null;
            };
            const de = (x, y) => {
                const p = lab(x);
                const q = lab(y);
                return Math.hypot(p[0] - q[0], p[1] - q[1], p[2] - q[2]);
            };
            const best = Math.max(de(ink(a), ink(b)), mark(a) && mark(b) ? de(mark(a), mark(b)) : 0);
            return best >= 15 ? "" : "Delta E " + best.toFixed(1) + " between " + ' . json_encode($css) . ' + " and " +
                ' . json_encode($other) . ';');
    }

    /**
     * JavaScript for the look-different step: look(el) reads an element's colours, edges and marks; differences(a, b)
     * lists how two looks differ by the D1 rule. Needs the colour helpers.
     *
     * @return string JavaScript declaring look() and differences()
     */
    private function look_helpers(): string {
        return 'const shadowsOf = (s) => String(s).split(/,(?![^(]*\\))/).filter((p) => p.trim() !== "none" && p.trim() !== "")
                .map((p) => {
                    const sizes = (p.replace(/rgba?\\([^)]*\\)/, "").match(/-?[0-9.]+px/g) ||
                        []).map((v) => Math.abs(parseFloat(v)));
                    const geo = (p.replace(/rgba?\\([^)]*\\)/, "").match(/-?[0-9.]+px/g) || []).join(" ");
                    return {inset: /inset/.test(p), colour: parse(p), geo: geo,
                        size: Math.max(sizes[0] || 0, sizes[1] || 0, (sizes[2] || 0) / 2, sizes[3] || 0)};
                });
            const look = (el) => {
                const s = getComputedStyle(el);
                const back = behind(el);
                const out = el.parentElement ? behind(el.parentElement) : [255, 255, 255];
                const r = el.getBoundingClientRect();
                const half = Math.min(r.width, r.height) / 2;
                const text = (el.innerText || el.value || "").trim();
                let fg = parse(s.color);
                let ink = false;
                if (!text) {
                    const icon = [...el.querySelectorAll("svg, i.icon, i.fa, .icon")].find((i) => i.checkVisibility());
                    if (icon) {
                        const is = getComputedStyle(icon);
                        const f = icon.tagName.toLowerCase() === "svg" && is.fill && !/^(none|url)/.test(is.fill) ? is.fill :
                            is.color;
                        if (parse(f)) {
                            fg = parse(f);
                            ink = true;
                        }
                    }
                }
                const edges = new Set();
                for (const side of ["Top", "Right", "Bottom", "Left"]) {
                    const c = parse(s["border" + side + "Color"]);
                    if (parseFloat(s["border" + side + "Width"]) >= 0.5 && !/none|hidden/.test(s["border" + side + "Style"]) &&
                            c && c[3] > 0 && ratio(over(c, out), back) >= 3) {
                        edges.add(side.toLowerCase() + ":" + s["border" + side + "Style"] + ":" +
                            (parseFloat(s["border" + side + "Width"]) >= 1.5 ? "thick" : "thin"));
                    }
                }
                const oc = parse(s.outlineColor);
                if (s.outlineStyle !== "none" && parseFloat(s.outlineWidth) >= 0.5 && oc && oc[3] > 0 &&
                        ratio(over(oc, out), parseFloat(s.outlineOffset) < 0 ? back : out) >= 3) {
                    edges.add("outline:" + s.outlineStyle + ":" + (parseFloat(s.outlineWidth) >= 1.5 ? "thick" : "thin"));
                }
                for (const sh of shadowsOf(s.boxShadow)) {
                    if (sh.size < 0.75 || !sh.colour || sh.colour[3] === 0 || (sh.inset && sh.size >= half)) {
                        continue;
                    }
                    const against = sh.inset ? back : out;
                    if (ratio(over(sh.colour, against), against) >= 3) {
                        edges.add((sh.inset ? "inset:" : "ring:") + sh.geo);
                    }
                }
                let opacity = 1;
                for (let e = el; e; e = e.parentElement) {
                    opacity *= parseFloat(getComputedStyle(e).opacity);
                }
                const inner = el.querySelector("a, span, strong, b, em, i:not(.icon)");
                const is = inner ? getComputedStyle(inner) : null;
                const pseudo = (which) => {
                    const p = getComputedStyle(el, which);
                    if (!p.content || p.content === "none" || p.content === "normal") {
                        return "";
                    }
                    if (p.display === "none") {
                        return "";
                    }
                    const c = parse(p.backgroundColor);
                    if (p.content === "\"\"") {
                        // An empty pseudo-element is a mark only when it is drawn: a filled shape with a size, 3:1
                        // against what is behind the element.
                        const size = parseFloat(p.width) > 0 && parseFloat(p.height) > 0;
                        const filled = c && c[3] > 0 && ratio(over(c, back), back) >= 3;
                        // Its shape counts as a mark, not its colour: two dots of different hues are the same mark.
                        return size && (filled || p.backgroundImage !== "none" || parseFloat(p.borderTopWidth) > 0) ?
                            "shape " + p.width + " " + p.height + " " + p.borderRadius : "";
                    }
                    return p.content;
                };
                const icons = [...el.querySelectorAll("i.icon, i.fa, .icon, img, svg")].filter((i) => i.checkVisibility())
                    .map((i) => i.tagName === "IMG" ? "img" : (i.getAttribute("class") || i.tagName).split(/\s+/)
                        .filter((c) => /^fa-(?!fw|solid|regular)|^icon$/.test(c)).join(".")).join(" ");
                return {
                    text: !!text, ink: ink, fg: fg ? over(fg, back) : back, bg: back, edges: [...edges].sort().join(","),
                    underline: /underline/.test(s.textDecorationLine) ? s.textDecorationStyle :
                        (!!is && /underline/.test(is.textDecorationLine) ? is.textDecorationStyle : ""),
                    bold: Math.max(parseFloat(s.fontWeight), is ? parseFloat(is.fontWeight) : 0) >= 600,
                    italic: s.fontStyle === "italic" || (!!is && is.fontStyle === "italic"),
                    dim: opacity <= 0.7, before: pseudo("::before"), after: pseudo("::after"), icons: icons,
                    image: s.backgroundImage !== "none" ? s.backgroundImage : "",
                    native: /^(checkbox|radio)$/.test(el.type) && (s.appearance || s.webkitAppearance) !== "none" ?
                        String(el.checked) : "",
                };
            };
            const differences = (a, b) => {
                const how = [];
                if (ratio(a.bg, b.bg) >= 3) {
                    how.push("background " + ratio(a.bg, b.bg).toFixed(2) + ":1");
                }
                if ((a.text || a.ink) && (b.text || b.ink) && ratio(a.fg, b.fg) >= 3) {
                    how.push("text colour " + ratio(a.fg, b.fg).toFixed(2) + ":1");
                }
                if (a.edges !== b.edges) {
                    how.push("edges [" + a.edges + "] against [" + b.edges + "]");
                }
                for (const k of ["underline", "bold", "italic", "dim", "before", "after", "icons", "image", "native"]) {
                    if (a[k] !== b[k]) {
                        how.push(k);
                    }
                }
                return how;
            };';
    }

    /**
     * Check the contrast of an element's text colour against what is behind it.
     *
     * @Then /^the "(?P<css>[^"]*)" element should have a text contrast of at least (?P<min>[0-9.]+):1$/
     * @param string $css
     * @param string $min
     */
    public function the_element_should_have_text_contrast(string $css, string $min): void {
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const back = behind(el);
            const fg = parse(getComputedStyle(el).color);
            if (!fg) {
                return "Unreadable colour " + getComputedStyle(el).color;
            }
            const r = ratio(over(fg, back), back);
            return r >= ' . (float) $min . ' ? "" : "Contrast " + r.toFixed(2) + ":1 (text " + getComputedStyle(el).color +
                " on rgb(" + back.map(Math.round).join(", ") + "))";');
    }

    /**
     * Check the APCA contrast of an activity's icon, as painted by the plugin's SVG filter, against what is behind it.
     * The filter floods the icon's shape with one colour, read from the filter's feFlood; Chrome cannot report a
     * filtered pixel's colour.
     *
     * @Then /^the activity icon for "(?P<name>[^"]*)" should have an APCA contrast of at least (?P<min>[0-9.]+)$/
     * @param string $name activity name
     * @param string $min Lc
     */
    public function the_activity_icon_should_have_apca_contrast(string $name, string $min): void {
        $this->check_script($this->activity_icon_script($name) . '
            const m = String(getComputedStyle(icon).filter).match(/#(la-icon-[a-z]+)/);
            if (!m) {
                return "The icon of " + ' . json_encode($name) . ' + " does not use a plugin filter: " +
                    getComputedStyle(icon).filter;
            }
            const flood = document.querySelector("#" + m[1] + " feFlood");
            const fg = flood && parse(getComputedStyle(flood).floodColor);
            if (!fg) {
                return "No flood colour for " + m[1];
            }
            const back = behind(icon);
            const y = (rgb) => {
                const v = 0.2126729 * Math.pow(rgb[0] / 255, 2.4) + 0.7151522 * Math.pow(rgb[1] / 255, 2.4) +
                    0.0721750 * Math.pow(rgb[2] / 255, 2.4);
                return v < 0.022 ? v + Math.pow(0.022 - v, 1.414) : v;
            };
            const yt = y(over(fg, back));
            const yb = y(back);
            const s = yb > yt ? (Math.pow(yb, 0.56) - Math.pow(yt, 0.57)) * 1.14
                : (Math.pow(yb, 0.65) - Math.pow(yt, 0.62)) * 1.14;
            const lc = Math.abs(s) < 0.1 ? 0 : (yb > yt ? (s - 0.027) : (s + 0.027)) * 100;
            return Math.abs(lc) >= ' . (float) $min . ' ? "" : "Lc " + lc.toFixed(1) + " (icon " +
                getComputedStyle(flood).floodColor + " on rgb(" + back.map(Math.round).join(", ") + "))";');
    }

    /**
     * Check the WCAG 2 contrast ratio of an activity's icon, as painted by the plugin's SVG filter, against what is
     * behind it. The icon colours are held to APCA and WCAG 2 both; this step is the WCAG 2 half.
     *
     * @Then /^the activity icon for "(?P<name>[^"]*)" should have a contrast ratio of at least (?P<min>[0-9.]+)$/
     * @param string $name activity name
     * @param string $min ratio
     */
    public function the_activity_icon_should_have_contrast_ratio(string $name, string $min): void {
        $this->check_script($this->activity_icon_script($name) . '
            const m = String(getComputedStyle(icon).filter).match(/#(la-icon-[a-z]+)/);
            if (!m) {
                return "The icon of " + ' . json_encode($name) . ' + " does not use a plugin filter: " +
                    getComputedStyle(icon).filter;
            }
            const flood = document.querySelector("#" + m[1] + " feFlood");
            const fg = flood && parse(getComputedStyle(flood).floodColor);
            if (!fg) {
                return "No flood colour for " + m[1];
            }
            const back = behind(icon);
            const r = ratio(over(fg, back), back);
            return r >= ' . (float) $min . ' ? "" : "Contrast " + r.toFixed(2) + ":1 (icon " +
                getComputedStyle(flood).floodColor + " on rgb(" + back.map(Math.round).join(", ") + "))";');
    }

    /**
     * Skip the scenario unless a theme is installed (Boost Union and Classic are not in every Moodle or CI run).
     *
     * @Given /^the "(?P<theme>[a-z_]+)" theme is installed$/
     * @param string $theme theme name, e.g. boost_union
     */
    public function the_theme_is_installed(string $theme): void {
        if (!core_component::get_component_directory('theme_' . $theme)) {
            throw new \Moodle\BehatExtension\Exception\SkippedException("theme_$theme is not installed");
        }
    }

    /**
     * Reset the theme caches, as saving a theme setting does, then compile the site theme's stylesheet and keep it in
     * core's post-processed CSS cache, as styles.php does after sending its fallback sheet, so the next page reads the
     * theme's own icon colours (local\theme_icons). Config set by a step does not reset the theme caches itself.
     *
     * @Given /^the site theme's stylesheet is compiled$/
     */
    public function the_site_theme_stylesheet_is_compiled(): void {
        theme_reset_all_caches();
        $theme = theme_config::load(get_config('core', 'theme'));
        $theme->set_css_content_cache($theme->get_css_content());
    }

    /**
     * Skip the scenario unless Boost paints activity icons from filter chains (Moodle 4.5) or from colours (5.x),
     * read from Boost's own SCSS rather than the Moodle version.
     *
     * @Given /^Boost paints activity icons from (?P<form>filter chains|colours)$/
     * @param string $form
     */
    public function boost_paints_activity_icons_from(string $form): void {
        $variables = core_component::get_component_directory('theme_boost') . '/scss/moodle/variables.scss';
        $chains = str_contains((string) file_get_contents($variables), '$activity-icon-administration-filter');
        if ($chains !== ($form === 'filter chains')) {
            throw new \Moodle\BehatExtension\Exception\SkippedException("Boost does not paint activity icons from $form");
        }
    }

    /**
     * Skip the scenario unless Boost Union offers a setting (its block tints exist on its Moodle 4.5 line only).
     *
     * @Given /^Boost Union has the "(?P<name>[a-z]+)" setting$/
     * @param string $name setting name
     */
    public function boost_union_has_the_setting(string $name): void {
        $dir = core_component::get_component_directory('theme_boost_union');
        if (!$dir || !str_contains((string) file_get_contents($dir . '/settings.php'), "'theme_boost_union/" . $name . "'")) {
            throw new \Moodle\BehatExtension\Exception\SkippedException("Boost Union has no $name setting");
        }
    }

    /**
     * Check that the scheme's colour for a purpose keeps the hue of a colour (OKLCH hue within 3 degrees), as
     * colour\purpose lifts or lowers only its lightness.
     *
     * @Then /^the scheme's "(?P<purpose>[a-z]+)" icon colour should keep the hue of "(?P<hex>#[0-9a-fA-F]{6})"$/
     * @param string $purpose
     * @param string $hex
     */
    public function the_scheme_icon_colour_should_keep_the_hue(string $purpose, string $hex): void {
        $rgb = 'rgb(' . implode(', ', array_map('hexdec', str_split(substr($hex, 1), 2))) . ')';
        $this->check_script('const flood = document.querySelector("#la-icon-' . $purpose . ' feFlood");
            const fg = flood && parse(getComputedStyle(flood).floodColor);
            if (!fg) {
                return "No flood colour for la-icon-' . $purpose . '";
            }
            const hue = (rgb) => {
                const lin = rgb.slice(0, 3).map((v) => {
                    v /= 255;
                    return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
                });
                const l = Math.cbrt(0.4122214708 * lin[0] + 0.5363325363 * lin[1] + 0.0514459929 * lin[2]);
                const m = Math.cbrt(0.2119034982 * lin[0] + 0.6806995451 * lin[1] + 0.1073969566 * lin[2]);
                const s = Math.cbrt(0.0883024619 * lin[0] + 0.2817188376 * lin[1] + 0.6299787005 * lin[2]);
                const a = 1.9779984951 * l - 2.4285922050 * m + 0.4505937099 * s;
                const b = 0.0259040371 * l + 0.7827717662 * m - 0.8086757660 * s;
                return (Math.atan2(b, a) * 180 / Math.PI + 360) % 360;
            };
            const want = parse(' . json_encode($rgb) . ');
            const d = Math.abs(hue(fg) - hue(want));
            return Math.min(d, 360 - d) < 3 ? "" : "Hue " + hue(fg).toFixed(1) + " (" + getComputedStyle(flood).floodColor +
                ") is not the hue of ' . $hex . ' (" + hue(want).toFixed(1) + ")";');
    }

    /**
     * Check which filter, if any of the plugin's, paints an element (an icon outside an activity row).
     *
     * @Then /^the "(?P<css>[^"]*)" element should (?P<not>not )?use the filter "(?P<id>[^"]*)"$/
     * @param string $css
     * @param string $not
     * @param string $id filter id, e.g. la-icon-content
     */
    public function the_element_should_use_filter(string $css, string $not, string $id): void {
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const f = String(getComputedStyle(el).filter);
            const uses = f.indexOf("#" + ' . json_encode($id) . ') !== -1;
            return uses === ' . ($not === '' ? 'true' : 'false') . ' ? "" : ' . json_encode($css) . ' + " has filter " + f;');
    }

    /**
     * Check which filter, if any of the plugin's, paints an activity's icon.
     *
     * @Then /^the activity icon for "(?P<name>[^"]*)" should (?P<not>not )?use the filter "(?P<id>[^"]*)"$/
     * @param string $name activity name
     * @param string $not
     * @param string $id filter id, e.g. la-icon-content
     */
    public function the_activity_icon_should_use_filter(string $name, string $not, string $id): void {
        $this->check_script($this->activity_icon_script($name) . '
            const f = String(getComputedStyle(icon).filter);
            const uses = f.indexOf("#" + ' . json_encode($id) . ') !== -1;
            return uses === ' . ($not === '' ? 'true' : 'false') . ' ? "" : "The icon of " + ' . json_encode($name) . ' +
                " has filter " + f;');
    }

    /**
     * Script that finds an activity's icon by the activity's name, as "icon", or returns an error.
     *
     * @param string $name
     * @return string
     */
    private function activity_icon_script(string $name): string {
        return 'const item = Array.from(document.querySelectorAll(".activity-item")).find((el) => {
                const n = el.querySelector(".activityname");
                return n && n.textContent.trim().indexOf(' . json_encode($name) . ') === 0;
            });
            const icon = item && item.querySelector(".activityiconcontainer .activityicon, .activityiconcontainer .icon");
            if (!icon) {
                return "No activity icon for " + ' . json_encode($name) . ';
            }';
    }

    /**
     * Check that an element stands out from what is behind it (non-text contrast 3:1), by its fill or its border.
     *
     * @Then /^the "(?P<css>[^"]*)" element should stand out from its background$/
     * @param string $css
     */
    public function the_element_should_stand_out(string $css): void {
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const s = getComputedStyle(el);
            const back = behind(el.parentElement);
            const fill = parse(s.backgroundColor);
            const edge = parse(s.borderTopColor);
            const best = Math.max(fill && fill[3] > 0 ? ratio(over(fill, back), back) : 1,
                edge && parseFloat(s.borderTopWidth) > 0 && s.borderTopStyle !== "none" ? ratio(over(edge, back), back) : 1);
            return best >= 3 ? "" : "Contrast " + best.toFixed(2) + ":1 (fill " + s.backgroundColor + ", border " +
                s.borderTopWidth + " " + s.borderTopColor + " on rgb(" + back.map(Math.round).join(", ") + "))";');
    }

    /**
     * Give an element keyboard focus, so :focus-visible styles apply to the computed-style steps that follow.
     *
     * @When /^I give "(?P<css>[^"]*)" keyboard focus$/
     * @param string $css
     */
    public function i_give_keyboard_focus(string $css): void {
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            el.focus();
            return el.matches(":focus-visible") ? "" : "Could not give " + ' . json_encode($css) . ' + " keyboard focus";');
    }

    /**
     * Give an element keyboard focus (it must match :focus-visible) and check its focus indicator.
     *
     * The indicator must change the element's look, and must be an outline of at least 2px with 3:1 contrast against
     * what is behind the element.
     *
     * @Then /^the "(?P<css>[^"]*)" element should show a keyboard focus indicator$/
     * @param string $css
     */
    public function the_element_should_show_a_focus_indicator(string $css): void {
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const props = ["outline-style", "outline-width", "outline-color", "outline-offset", "box-shadow"];
            const look = () => props.map((p) => p + ": " + getComputedStyle(el).getPropertyValue(p)).join("; ");
            el.blur();
            const before = look();
            el.focus();
            if (!el.matches(":focus-visible")) {
                return "Could not give " + ' . json_encode($css) . ' + " keyboard focus (:focus-visible)";
            }
            const after = look();
            if (before === after) {
                return "Same look with and without focus: " + after;
            }
            const s = getComputedStyle(el);
            const colour = parse(s.outlineColor);
            if (s.outlineStyle === "none" || parseFloat(s.outlineWidth) < 2 || !colour) {
                return "No focus outline of at least 2px: " + after;
            }
            const back = behind(el.parentElement);
            const r = ratio(over(colour, back), back);
            return r >= 3 ? "" : "Focus outline contrast " + r.toFixed(2) + ":1 (" + s.outlineColor + " on rgb(" +
                back.map(Math.round).join(", ") + "))";');
    }

    /**
     * Make every Bootstrap 5 custom property (--bs-*) undefined on the page, as on Moodle 4.5 (Bootstrap 4).
     *
     * Each one is set to the CSS-wide keyword initial on <html>, which makes it the guaranteed-invalid value, so
     * var(--bs-x) behaves as it does where --bs-x was never declared.
     *
     * @Given the page has no Bootstrap 5 custom properties
     */
    public function the_page_has_no_bootstrap5_properties(): void {
        $this->check_script('const names = new Set();
            const walk = (list) => {
                for (const rule of list) {
                    if (rule.cssRules) {
                        walk(rule.cssRules);
                    }
                    if (rule.style) {
                        for (const p of rule.style) {
                            if (p.startsWith("--bs-")) {
                                names.add(p);
                            }
                        }
                    }
                }
            };
            for (const sheet of document.styleSheets) {
                try {
                    walk(sheet.cssRules);
                } catch (e) {
                    continue;
                }
            }
            names.forEach((n) => document.documentElement.style.setProperty(n, "initial"));
            const probe = getComputedStyle(document.documentElement).getPropertyValue("--bs-primary");
            // On a real Bootstrap 4 theme (Moodle 4.5) --bs-primary is never declared, so there is nothing to remove.
            if (probe !== "") {
                return "Could not undefine the Bootstrap 5 properties (found " + names.size + ", --bs-primary: " + probe + ")";
            }
            return "";');
    }

    /**
     * Add core-style controls to the main region: a link, a plain list item, a moodleform submit input, checkboxes,
     * radios, a text field, a select, pagination with a current page, a menu with an active item and a MathJax span,
     * marked up as core's templates render them. Steps name the fixture's own controls (#la-test-select), since
     * #region-main also holds the plugin's hidden read-aloud bar and whatever the page has.
     *
     * @Given the main region contains core controls
     */
    public function the_main_region_contains_core_controls(): void {
        $html = '<div id="la-test-controls">
            <p><a id="la-test-link" href="#">A test link</a></p>
            <ul><li id="la-test-item">A list item in text</li></ul>
            <input type="submit" class="btn btn-primary" id="la-test-submit" value="Save changes">
            <input type="checkbox" class="form-check-input" id="la-test-checked" checked>
            <input type="checkbox" class="form-check-input" id="la-test-unchecked">
            <input type="radio" class="form-check-input" name="la-test-r" id="la-test-radio" checked>
            <input type="radio" class="form-check-input" name="la-test-r2" id="la-test-radio-off">
            <input type="text" class="form-control" id="la-test-text" value="Typed text">
            <select class="custom-select form-select" id="la-test-select"><option>One</option><option>Two</option></select>
            <nav><ul class="pagination">
                <li class="page-item"><a href="#" class="page-link">1</a></li>
                <li class="page-item active"><a href="#" class="page-link" id="la-test-page" aria-current="page">2</a></li>
            </ul></nav>
            <div class="dropdown-menu show" style="position: static">
                <a class="dropdown-item" href="#">One</a>
                <a class="dropdown-item active" id="la-test-menuitem" href="#" aria-current="true">Two</a>
            </div>
            <span class="MathJax"><span id="la-test-maths">x</span></span>
        </div>';
        $this->check_script('const main = document.querySelector("#region-main");
            if (!main) {
                return "No #region-main on this page";
            }
            main.insertAdjacentHTML("afterbegin", ' . json_encode($html) . ');
            return "";');
    }

    /**
     * Add Moodle's state markup to the main region, each state beside a neighbour without it, marked up as core's
     * templates render them: current, chosen and pressed items (a pressed editor button too, as TinyMCE marks it);
     * changed and overridden grades; disabled controls; coloured and grey badges and a pill;
     * statuses; a progress bar; hidden items; and a text link to focus. Ids start la-st-.
     *
     * @Given the main region contains Moodle state markup
     */
    public function the_main_region_contains_moodle_state_markup(): void {
        $html = '<div id="la-st">
            <nav><ul class="pagination">
                <li class="page-item disabled"><a href="#" class="page-link" id="la-st-page-disabled"
                    aria-disabled="true">Previous</a></li>
                <li class="page-item"><a href="#" class="page-link" id="la-st-page-other">1</a></li>
                <li class="page-item active"><a href="#" class="page-link" id="la-st-page-current" aria-current="page">2</a></li>
            </ul></nav>
            <ol class="breadcrumb"><li class="breadcrumb-item"><a href="#" id="la-st-crumb-link">Course</a></li>
                <li class="breadcrumb-item active"><span id="la-st-crumb-current" aria-current="page">Essay</span></li></ol>
            <div class="list-group"><a href="#" class="list-group-item list-group-item-action active"
                id="la-st-list-active">Chosen</a>
                <a href="#" class="list-group-item list-group-item-action" id="la-st-list-other">Other</a></div>
            <div class="btn-group"><button type="button" class="btn btn-outline-secondary active" aria-pressed="true"
                id="la-st-toggle-pressed">Card</button>
                <button type="button" class="btn btn-outline-secondary" aria-pressed="false"
                    id="la-st-toggle-unpressed">List</button></div>
            <div class="tox"><div class="tox-toolbar"><button type="button" class="tox-tbtn tox-tbtn--enabled" aria-pressed="true"
                id="la-st-tox-pressed">B</button>
                <button type="button" class="tox-tbtn" aria-pressed="false" id="la-st-tox-plain">I</button>
                <button type="button" class="tox-tbtn tox-tbtn--disabled" aria-disabled="true"
                    id="la-st-tox-disabled">U</button></div></div>
            <ul class="nav nav-tabs"><li class="nav-item"><a class="nav-link active" aria-current="page" href="#"
                id="la-st-tab-current">Current</a></li>
                <li class="nav-item"><a class="nav-link" href="#" id="la-st-tab-other">Other</a></li>
                <li class="nav-item"><a class="nav-link disabled" aria-disabled="true" href="#"
                    id="la-st-tab-disabled">Disabled</a></li></ul>
            <table class="generaltable table"><tbody>
                <tr class="selectedrow"><td id="la-st-row-ticked">Ticked</td><td>1</td></tr>
                <tr class="table-active"><td id="la-st-row-active">Active</td><td>2</td></tr>
                <tr class="table-success"><td id="la-st-row-success">Success</td><td>3</td></tr>
                <tr class="table-warning"><td id="la-st-row-warning">Warning</td><td>4</td></tr>
                <tr class="table-danger"><td id="la-st-row-danger">Danger</td><td>5</td></tr>
                <tr><td id="la-st-row-plain">Plain</td><td>6</td></tr>
                <tr><td class="quickgrademodified" id="la-st-cell-quickgrade">70</td><td class="ajaxoverridden"
                    id="la-st-cell-overridden">80</td>
                    <td id="la-st-cell-plain">60</td></tr>
                <tr><td class="gradepass" id="la-st-grade-pass">Pass 70</td><td class="gradefail" id="la-st-grade-fail">Fail 20</td>
                    <td id="la-st-grade-plain">50</td></tr>
            </tbody></table>
            <div class="submissionstatussubmitted" id="la-st-status-submitted">Submitted for grading</div>
            <div class="submissionstatusdraft" id="la-st-status-draft">Draft (not submitted)</div>
            <div class="submissionstatus" id="la-st-status-none">No submission</div>
            <p><span class="text-warning" id="la-st-text-warning">Warning text</span> <span class="text-danger"
                id="la-st-text-danger">Danger text</span>
                <span class="text-success" id="la-st-text-success">Success text</span> <span id="la-st-text-plain">Plain text</span>
                <span class="dimmed_text" id="la-st-dimmed">Hidden from students</span>
                <a href="#" id="la-st-link">A text link</a></p>
            <div class="dropdown-menu show" style="position: static">
                <a class="dropdown-item" href="#" id="la-st-menu-enabled">Enabled</a>
                <button type="button" class="dropdown-item" disabled id="la-st-menu-disabled-button">Disabled button</button>
                <a class="dropdown-item disabled" aria-disabled="true" href="#" id="la-st-menu-disabled-link">Disabled link</a>
            </div>
            <form class="mform"><label for="la-st-field-editable" id="la-st-label">Name</label>
                <input type="text" class="form-control" id="la-st-field-editable" value="Editable">
                <input type="text" class="form-control is-invalid" id="la-st-field-invalid" value="Wrong">
                <div class="invalid-feedback d-block" id="la-st-error">Required</div>
                <input type="text" class="form-control" id="la-st-field-disabled" value="Disabled" disabled>
                <input type="text" class="form-control" id="la-st-field-readonly" value="Read only" readonly>
                <select class="form-select custom-select" id="la-st-select-editable"><option>Editable</option></select>
                <select class="form-select custom-select" id="la-st-select-disabled" disabled><option>Disabled</option></select>
                <textarea class="form-control" id="la-st-area-disabled" disabled>Disabled</textarea>
                <button type="button" class="btn btn-secondary" id="la-st-btn-disabled" disabled>Save</button>
                <button type="button" class="btn btn-secondary" id="la-st-btn-enabled">Save</button>
            </form>
            <p><span class="badge bg-success text-white" id="la-st-badge-ok">Done</span>
                <span class="badge bg-danger text-white" id="la-st-badge-bad">Overdue</span>
                <span class="badge bg-secondary text-dark" id="la-st-badge-grey">Draft</span>
                <span class="badge rounded-pill bg-warning text-dark" id="la-st-pill-warn">3</span></p>
            <div class="progress" id="la-st-progress" style="height: 1rem"><div class="progress-bar" id="la-st-progress-bar"
                role="progressbar"
                style="width: 40%" aria-valuenow="40" aria-valuemin="0" aria-valuemax="100"></div></div>
        </div>';
        $this->check_script('const main = document.querySelector("#region-main");
            if (!main) {
                return "No #region-main on this page";
            }
            main.insertAdjacentHTML("afterbegin", ' . json_encode($html) . ');
            return "";');
    }

    /**
     * Emulate forced colours (Windows High Contrast) in Chrome through the DevTools protocol.
     *
     * The step checks the browser really forces colours: an author background colour must be replaced.
     *
     * @Given the browser emulates forced colours
     */
    public function the_browser_emulates_forced_colours(): void {
        $this->set_forced_colours('active');
        $this->forcedcolours = true;
        $this->check_script('if (!window.matchMedia("(forced-colors: active)").matches) {
                return "forced-colors: active does not match";
            }
            const probe = document.createElement("div");
            probe.style.backgroundColor = "rgb(1, 2, 3)";
            document.body.appendChild(probe);
            const forced = getComputedStyle(probe).backgroundColor;
            probe.remove();
            return forced === "rgb(1, 2, 3)" ? "The browser matches forced-colors but does not force colours" : "";');
    }

    /**
     * Stop forced-colours emulation after a scenario that started it, if its browser session is still open.
     *
     * When Moodle has already closed the session the emulation ended with it.
     *
     * @AfterScenario
     */
    public function stop_emulating_forced_colours(): void {
        if (!$this->forcedcolours) {
            return;
        }
        $this->forcedcolours = false;
        $session = $this->getSession();
        if ($session->isStarted() && $session->getDriver()->getWebDriver()) {
            $this->set_forced_colours('');
        }
    }

    /**
     * Set the emulated forced-colors media feature ('' resets it).
     *
     * @param string $value active, none or ''
     */
    private function set_forced_colours(string $value): void {
        $cdp = new \Facebook\WebDriver\Chrome\ChromeDevToolsDriver($this->getSession()->getDriver()->getWebDriver());
        $cdp->execute('Emulation.setEmulatedMedia', ['features' => [['name' => 'forced-colors', 'value' => $value]]]);
    }

    /**
     * Emulate a screen of an exact size in Chrome through the DevTools protocol (set it before the page loads).
     *
     * A desktop Chrome window has a minimum width of about 500px, so "I change viewport size to" cannot reach a 320px
     * phone. The step checks the page really sees the size.
     *
     * @Given /^the browser emulates a (?P<width>\d+)x(?P<height>\d+) screen$/
     * @param string $width
     * @param string $height
     */
    public function the_browser_emulates_a_screen(string $width, string $height): void {
        $cdp = new \Facebook\WebDriver\Chrome\ChromeDevToolsDriver($this->getSession()->getDriver()->getWebDriver());
        $metrics = ['width' => (int) $width, 'height' => (int) $height, 'deviceScaleFactor' => 1, 'mobile' => false];
        $cdp->execute('Emulation.setDeviceMetricsOverride', $metrics);
        $this->screenemulated = true;
        $this->check_script('return window.innerWidth === ' . (int) $width . ' && window.innerHeight === ' . (int) $height .
            ' ? "" : "The page sees " + window.innerWidth + "x" + window.innerHeight;');
    }

    /**
     * Stop screen-size emulation after a scenario that started it, if its browser session is still open.
     *
     * @AfterScenario
     */
    public function stop_emulating_screen(): void {
        if (!$this->screenemulated) {
            return;
        }
        $this->screenemulated = false;
        $session = $this->getSession();
        if ($session->isStarted() && $session->getDriver()->getWebDriver()) {
            $cdp = new \Facebook\WebDriver\Chrome\ChromeDevToolsDriver($session->getDriver()->getWebDriver());
            $cdp->execute('Emulation.clearDeviceMetricsOverride', []);
        }
    }

    /**
     * Check that the open panel's sticky header leaves most of the panel for the settings scrolling under it, and that
     * the panel stays within 80% of the viewport height (spec section 1: the header always stays visible and the panel
     * stays operable).
     *
     * @Then /^the accessibility panel header should take at most (?P<pct>\d+)% of the panel's height$/
     * @param string $pct
     */
    public function the_panel_header_should_take_at_most(string $pct): void {
        $this->check_script('const panel = document.getElementById("local-accessibility-panel");
            const head = panel && panel.querySelector(".la-head");
            if (!panel || !head || panel.hidden) {
                return "The accessibility panel is not open";
            }
            const p = panel.getBoundingClientRect().height;
            const h = head.getBoundingClientRect().height;
            if (p > window.innerHeight * 0.8 + 1) {
                return "Panel is " + p + "px tall in a " + window.innerHeight + "px viewport";
            }
            return h <= p * ' . ((int) $pct / 100) . ' ? "" : "Header is " + h + "px of a " + p + "px panel (" +
                Math.round(100 * h / p) + "%) at " + window.innerWidth + "x" + window.innerHeight;');
    }

    /**
     * Give the text contrast net time to measure what changed: it works on animation frames, after an
     * IntersectionObserver callback, and once more after a colour transition.
     *
     * @Given the contrast net has had time to run
     */
    public function the_contrast_net_has_had_time_to_run(): void {
        $this->getSession()->wait(700, 'false');
    }

    /**
     * Check whether the text contrast net changed an element's colour (it marks each one with data-la-contrast).
     *
     * @Then /^the "(?P<css>[^"]*)" element should (?P<not>not )?be changed by the contrast net$/
     * @param string $css
     * @param string $not
     */
    public function the_element_should_be_changed_by_the_contrast_net(string $css, string $not = ''): void {
        $this->the_contrast_net_has_had_time_to_run();
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const changed = el.hasAttribute("data-la-contrast");
            if (changed === ' . ($not ? 'true' : 'false') . ') {
                return ' . json_encode($css) . ' + (changed ? " was changed from " + el.getAttribute("data-la-contrast") +
                    " to " + getComputedStyle(el).color : " was not changed, its colour is " + getComputedStyle(el).color);
            }
            return "";');
    }

    /**
     * Check the APCA contrast of an element's text against what is behind it (|Lc|, either polarity).
     *
     * @Then /^the "(?P<css>[^"]*)" element should have an APCA text contrast of at least (?P<min>[0-9.]+)$/
     * @param string $css
     * @param string $min
     */
    public function the_element_should_have_apca_text_contrast(string $css, string $min): void {
        $this->the_contrast_net_has_had_time_to_run();
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const back = behind(el);
            const fg = parse(getComputedStyle(el).color);
            const y = (c) => {
                const v = 0.2126729 * Math.pow(c[0] / 255, 2.4) + 0.7151522 * Math.pow(c[1] / 255, 2.4) +
                    0.0721750 * Math.pow(c[2] / 255, 2.4);
                return v < 0.022 ? v + Math.pow(0.022 - v, 1.414) : v;
            };
            const yt = y(over(fg, back));
            const yb = y(back);
            let lc = 0;
            if (yb > yt) {
                const s = (Math.pow(yb, 0.56) - Math.pow(yt, 0.57)) * 1.14;
                lc = s < 0.1 ? 0 : (s - 0.027) * 100;
            } else {
                const s = (Math.pow(yb, 0.65) - Math.pow(yt, 0.62)) * 1.14;
                lc = s > -0.1 ? 0 : (s + 0.027) * 100;
            }
            return Math.abs(lc) >= ' . (float) $min . ' ? "" : "APCA Lc " + lc.toFixed(1) + " (text " +
                getComputedStyle(el).color + " on rgb(" + back.map(Math.round).join(", ") + "))";');
    }

    /**
     * Check that an element's text colour keeps the OKLCH hue of a given colour, within 8 degrees.
     *
     * @Then /^the text colour of "(?P<css>[^"]*)" should keep the hue of "(?P<hex>#[0-9a-fA-F]{6})"$/
     * @param string $css
     * @param string $hex
     */
    public function the_text_colour_should_keep_the_hue_of(string $css, string $hex): void {
        $this->the_contrast_net_has_had_time_to_run();
        $this->check_script('const el = document.querySelector(' . json_encode($css) . ');
            if (!el) {
                return "No element matches " + ' . json_encode($css) . ';
            }
            const hue = (c) => {
                const f = (v) => {
                    v /= 255;
                    return v <= 0.04045 ? v / 12.92 : Math.pow((v + 0.055) / 1.055, 2.4);
                };
                const [r, g, b] = c.slice(0, 3).map(f);
                const l = Math.cbrt(0.4122214708 * r + 0.5363325363 * g + 0.0514459929 * b);
                const m = Math.cbrt(0.2119034982 * r + 0.6806995451 * g + 0.1073969566 * b);
                const s = Math.cbrt(0.0883024619 * r + 0.2817188376 * g + 0.6299787005 * b);
                const a = 1.9779984951 * l - 2.4285922050 * m + 0.4505937099 * s;
                const bb = 0.0259040371 * l + 0.7827717662 * m - 0.8086757660 * s;
                return Math.atan2(bb, a) * 180 / Math.PI;
            };
            const want = ' . json_encode(strtolower($hex)) . ';
            const ref = [1, 3, 5].map((i) => parseInt(want.substr(i, 2), 16));
            const got = parse(getComputedStyle(el).color);
            let d = Math.abs(hue(got) - hue(ref)) % 360;
            d = d > 180 ? 360 - d : d;
            return d <= 8 ? "" : "Hue moved " + d.toFixed(1) + " degrees (" + getComputedStyle(el).color + " against " +
                want + ")";');
    }

    /**
     * Add a class to an element, as a page script would after load.
     *
     * @When /^I add the class "(?P<class>[^"]*)" to "(?P<css>[^"]*)"$/
     * @param string $class
     * @param string $css
     */
    public function i_add_the_class_to(string $class, string $css): void {
        $this->execute_script('document.querySelector(' . json_encode($css) . ').classList.add(' . json_encode($class) .
            ');');
    }

    /**
     * Switch the colour scheme off without a reload, as colour.js does for a live change: remove the attribute and
     * announce the change.
     *
     * @When the colour scheme is switched off without a reload
     */
    public function the_colour_scheme_is_switched_off_without_a_reload(): void {
        $this->execute_script('document.documentElement.removeAttribute("data-a11y-colour");
            document.dispatchEvent(new CustomEvent("local_accessibility:changed",
                {detail: {feature: "colour", value: "default"}}));');
    }

    /**
     * Add a long table to the main region, and start recording long tasks from that moment.
     *
     * @When /^a table of (?P<rows>\d+) rows with class "(?P<class>[^"]*)" is added to the main region$/
     * @param string $rows
     * @param string $class
     */
    public function a_long_table_is_added_to_the_main_region(string $rows, string $class): void {
        $this->execute_script('(function(rows, cls) {
            window.laLongTasks = [];
            new PerformanceObserver((list) => list.getEntries().forEach((e) => window.laLongTasks.push(e)))
                .observe({type: "longtask"});
            let html = "";
            for (let i = 0; i < rows; i++) {
                html += "<tr><td>Row " + i + "</td></tr>";
            }
            const table = document.createElement("table");
            table.id = "la-long-table";
            table.className = cls;
            table.innerHTML = html;
            const footer = document.querySelector("#region-main #sticky-footer");
            if (footer) {
                footer.before(table);
            } else {
                document.getElementById("region-main").append(table);
            }
            window.laTableBuilt = performance.now();
        })(' . (int) $rows . ', ' . json_encode($class) . ');');
        $this->the_contrast_net_has_had_time_to_run();
    }

    /**
     * Check that the page's main thread was not blocked since the long table was added. The task that builds the
     * table itself started before the table existed and is the step's own, so it is not counted.
     *
     * @Then /^no task longer than (?P<ms>\d+) ms should have run since the table was added$/
     * @param string $ms
     */
    public function no_long_task_since_the_table(string $ms): void {
        $this->check_script('const long = (window.laLongTasks || []).filter((e) => e.startTime >= window.laTableBuilt &&
                e.duration > ' . (int) $ms . ');
            return long.length ? "Long tasks: " + long.map((e) => Math.round(e.duration) + " ms").join(", ") : "";');
    }

    /**
     * Check the first cell of the long table against a text contrast.
     *
     * @Then /^the first cell of that table should have a text contrast of at least (?P<min>[0-9.]+):1$/
     * @param string $min
     */
    public function the_first_cell_of_that_table_should_have_text_contrast(string $min): void {
        $this->the_contrast_net_has_had_time_to_run();
        $this->the_element_should_have_text_contrast('#la-long-table tr:first-child td', $min);
    }

    /**
     * Check that the net measured only part of the long table: what is near the screen, not every row.
     *
     * @Then /^fewer than (?P<max>\d+) cells of that table should be changed by the contrast net$/
     * @param string $max
     */
    public function fewer_than_cells_should_be_changed(string $max): void {
        $this->check_script('const n = document.querySelectorAll("#la-long-table td[data-la-contrast]").length;
            return n > 0 && n < ' . (int) $max . ' ? "" : n + " cells were changed";');
    }

    /**
     * Add HTML at the end of the main region, as content loaded after the page would be. From Moodle 5.3 the region
     * ends with the sticky course navigation footer, which would cover anything added after it, so the HTML goes in
     * just before that footer.
     *
     * @When /^the HTML "(?P<html>[^"]*)" is added to the main region$/
     * @param string $html
     */
    public function the_html_is_added_to_the_main_region(string $html): void {
        $this->execute_script('(function(html) {
            const footer = document.querySelector("#region-main #sticky-footer");
            if (footer) {
                footer.insertAdjacentHTML("beforebegin", html);
            } else {
                document.getElementById("region-main").insertAdjacentHTML("beforeend", html);
            }
        })(' . json_encode($html) . ');');
    }

    /**
     * Answer the page's next confirm() prompts with OK. A native dialog that opens inside a click step stops WebDriver
     * before a following "I accept the currently displayed dialog" step can run.
     *
     * @Given the page accepts confirmations
     */
    public function the_page_accepts_confirmations(): void {
        $this->execute_script('window.confirm = () => true;');
    }

    /**
     * Add a style sheet to the page, for example to stand in for a theme rule that is off on Behat sites.
     *
     * @Given /^the page has the extra style "(?P<css>[^"]*)"$/
     * @param string $css
     */
    public function the_page_has_the_extra_style(string $css): void {
        $this->execute_script('const s = document.createElement("style"); s.textContent = ' . json_encode($css) .
            '; document.head.appendChild(s);');
    }
}
