@local @local_accessibility @javascript @la_infobanner
Feature: Info banners and badges are marked in the info colour
  In order to tell an information banner from a link
  As a user with a colour scheme
  I need the info marker in the scheme's info colour, not its link colour

  Background:
    Given the following "users" exist:
      | username | firstname | lastname |
      | student1 | Sam       | Student  |

  Scenario Outline: An info alert's marker is the info colour, not the link colour
    Given the following "user preferences" exist:
      | user     | preference                 | value    |
      | student1 | local_accessibility_colour | <scheme> |
    And I log in as "student1"
    When the HTML "<div class='alert alert-info' id='la-info'>Notice</div>" is added to the main region
    Then the computed "border-left-color" of "#la-info" should be "<info>"

    Examples:
      | scheme       | info               |
      | dark         | rgb(91, 192, 222)  |
      | highcontrast | rgb(91, 192, 222)  |
      | cream        | rgb(0, 129, 150)   |

  Scenario: An info pill's marker is the info colour too
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I log in as "student1"
    When the HTML "<span class='badge rounded-pill bg-info text-dark' id='la-pill'>New</span>" is added to the main region
    Then the computed "border-left-color" of "#la-pill" should be "rgb(91, 192, 222)"

  Scenario: An alert with no type has no coloured marker
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    And I log in as "student1"
    When the HTML "<div class='alert' id='la-plain'>Notice</div>" is added to the main region
    Then the computed "border-left-width" of "#la-plain" should not be "4px"
    And the computed "border-left-width" of "#la-plain" should not be "16px"
