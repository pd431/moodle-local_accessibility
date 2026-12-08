@local @local_accessibility @javascript @la_text_contrast_net
Feature: Under a colour scheme, text that still fails contrast is made darker or lighter until it passes
  In order to read text that no direct rule in the plugin's stylesheet reached
  As a user of a colour scheme
  I need every visible piece of text held to the scheme's contrast floor, whatever painted it

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |
    And the following "courses" exist:
      | fullname | shortname | summary |
      | Course 1 | C1        |         |
    And the following "course enrolments" exist:
      | user     | course | role    |
      | student1 | C1     | student |
    And the following "activities" exist:
      | activity | course | idnumber | name   | content            |
      | page     | C1     | page1    | Sample | <p>Sample text</p> |
    And the following config values are set as admin:
      | textcontrastnet | 1 | local_accessibility |

  Scenario: Dark text that no rule repainted is lightened on a dark scheme, keeping its hue
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-missed { color: #6a1b1b !important; }"
    When the HTML "<p id='t-missed' class='la-missed'>Missed by every rule</p>" is added to the main region
    Then the "#t-missed" element should be changed by the contrast net
    And the "#t-missed" element should have a text contrast of at least 4.5:1
    And the "#t-missed" element should have an APCA text contrast of at least 75
    And the text colour of "#t-missed" should keep the hue of "#6a1b1b"

  Scenario: Light text is darkened on a light scheme
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | cream |
    And I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-missed { color: #c8c8c8 !important; }"
    When the HTML "<p id='t-missed' class='la-missed'>Missed by every rule</p>" is added to the main region
    Then the "#t-missed" element should be changed by the contrast net
    And the "#t-missed" element should have a text contrast of at least 4.5:1
    And the "#t-missed" element should have an APCA text contrast of at least 75

  Scenario: Text that passes is left alone, and large text is held to the large-text floor
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    When the HTML "<p id='t-fine'>Sample</p><h2 id='t-large' style='font-size: 28px; color: #c8c8c8 !important;'>Large</h2><p id='t-small' style='font-size: 16px; color: #c8c8c8 !important;'>Small</p>" is added to the main region
    Then the "#t-fine" element should not be changed by the contrast net
    And the "#t-large" element should not be changed by the contrast net
    And the computed "color" of "#t-large" should be "rgb(200, 200, 200)"
    And the "#t-small" element should be changed by the contrast net
    And the "#t-small" element should have an APCA text contrast of at least 75

  Scenario: Text the net cannot judge or must not touch is skipped
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-missed { color: #222222 !important; }"
    When the HTML "<div style='background-image: linear-gradient(#fff, #eee);'><p id='t-grad' class='la-missed'>On a gradient</p></div><button id='t-disabled' class='btn la-missed' disabled>Disabled</button><div contenteditable='true'><p id='t-edit' class='la-missed'>Being edited</p></div><span id='t-sr' class='sr-only visually-hidden la-missed'>Screen reader only</span>" is added to the main region
    Then the "#t-grad" element should not be changed by the contrast net
    And the "#t-disabled" element should not be changed by the contrast net
    And the "#t-edit" element should not be changed by the contrast net
    And the "#t-sr" element should not be changed by the contrast net

  Scenario: A hover colour the theme sets still shows on text the net changed
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-missed { color: #333333 !important; } html body #page .la-missed:hover { color: #ffd54f !important; }"
    When the HTML "<p><span id='t-link' class='la-missed' tabindex='0'>Hover me</span></p><p id='t-other'>Elsewhere</p>" is added to the main region
    Then the "#t-link" element should be changed by the contrast net
    And I hover "#t-link" "css_element"
    And the contrast net has had time to run
    And the computed "color" of "#t-link" should be "rgb(255, 213, 79)"
    And I hover "#t-other" "css_element"
    And the contrast net has had time to run
    And the "#t-link" element should have a text contrast of at least 4.5:1

  Scenario: Text whose class changes after load is measured again
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-later { color: #333333 !important; }"
    And the HTML "<p id='t-later'>Fine now</p>" is added to the main region
    And the "#t-later" element should not be changed by the contrast net
    When I add the class "la-later" to "#t-later"
    Then the "#t-later" element should be changed by the contrast net
    And the "#t-later" element should have a text contrast of at least 4.5:1

  Scenario: Two status texts told apart by hue keep their hues when the net lifts them
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    When the HTML "<p id='t-red' style='color: #7a0000 !important;'>Late</p><p id='t-green' style='color: #005a00 !important;'>On time</p>" is added to the main region
    Then the "#t-red" element should be changed by the contrast net
    And the "#t-green" element should be changed by the contrast net
    And the text colour of "#t-red" should keep the hue of "#7a0000"
    And the text colour of "#t-green" should keep the hue of "#005a00"
    And the "#t-red" element should differ in hue from the "#t-green" element

  Scenario: Switching the scheme off takes every change the net made off the page
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-missed { color: #333333 !important; }"
    And the HTML "<p id='t-missed' class='la-missed'>Missed</p>" is added to the main region
    And the "#t-missed" element should be changed by the contrast net
    When the colour scheme is switched off without a reload
    Then the "#t-missed" element should not be changed by the contrast net
    And the computed "color" of "#t-missed" should be "rgb(51, 51, 51)"
    And the page root should not have attribute "data-a11y-contrast-fixed"

  Scenario: Nothing runs without a colour scheme
    Given I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-missed { color: #f4f4f4 !important; }"
    When the HTML "<p id='t-missed' class='la-missed'>Missed</p>" is added to the main region
    Then the "#t-missed" element should not be changed by the contrast net
    And the page root should not have attribute "data-a11y-contrast-fixed"

  Scenario: Nothing runs when the site switch is off
    Given the following config values are set as admin:
      | textcontrastnet | 0 | local_accessibility |
    And the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-missed { color: #333333 !important; }"
    When the HTML "<p id='t-missed' class='la-missed'>Missed</p>" is added to the main region
    Then the "#t-missed" element should not be changed by the contrast net
    And the page root should not have attribute "data-a11y-contrast-fixed"

  Scenario: A very long table does not block the page, and only what is near the screen is measured
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I am on the "page1" "Activity" page logged in as "student1"
    And the page has the extra style "html body #page .la-missed td { color: #333333 !important; }"
    When a table of 5000 rows with class "la-missed" is added to the main region
    Then the first cell of that table should have a text contrast of at least 4.5:1
    And no task longer than 100 ms should have run since the table was added
    And fewer than 200 cells of that table should be changed by the contrast net
