@local @local_accessibility @javascript @la_restrictions
Feature: Restriction messages stay readable under a colour scheme
  In order to know why I cannot open an activity or section yet
  As a student or teacher using a colour scheme
  I need the restriction message to be readable and to sit on the scheme's own colours

  Background:
    Given the following "users" exist:
      | username | firstname | lastname | email               |
      | student1 | Sam       | Student  | sam@other.example   |
      | teacher1 | Tia       | Teacher  | tia@other.example   |
    And the following "courses" exist:
      | fullname | shortname |
      | Course 1 | C1        |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | student1 | C1     | student        |
      | teacher1 | C1     | editingteacher |
    And the following "activities" exist:
      | activity | course | name          | section | availability |
      | page     | C1     | One condition | 1       | {"op":"&","c":[{"type":"profile","sf":"email","op":"contains","v":"@school.example"}],"showc":[true]} |
      | page     | C1     | Two conditions | 1       | {"op":"&","c":[{"type":"profile","sf":"email","op":"contains","v":"@school.example"},{"type":"profile","sf":"firstname","op":"isequalto","v":"Nobody"}],"showc":[true,true]} |

  Scenario Outline: A student can read the restriction under each scheme
    Given the following "user preferences" exist:
      | user     | preference                 | value    |
      | student1 | local_accessibility_colour | <scheme> |
    When I am on the "Course 1" "course" page logged in as "student1"
    Then the ".activity-availability.availabilityinfo" element should have a text contrast of at least 4.5:1
    And the ".availabilityinfo .availability-excerpt" element should have a text contrast of at least 4.5:1
    And the ".availabilityinfo button[data-action='toggle-content'] .collapsed-content" element should have a text contrast of at least 4.5:1

    Examples:
      | scheme       |
      | dark         |
      | highcontrast |
      | yellowblack  |
      | vscodehc     |
      | cream        |
      | blackwhite   |

  Scenario: The restriction box sits on the scheme's second surface, apart from the activity card
    Given the following "user preferences" exist:
      | user     | preference                 | value |
      | student1 | local_accessibility_colour | dark  |
    When I am on the "Course 1" "course" page logged in as "student1"
    Then the computed "background-color" of ".activity-availability.availabilityinfo" should match that of ".drawer"
    And the ".activity-availability.availabilityinfo" element should look different from the ".activity-item" element

  Scenario: A teacher editing the course can read the restriction and its edit link
    Given the following "user preferences" exist:
      | user     | preference                 | value        |
      | teacher1 | local_accessibility_colour | highcontrast |
    When I am on the "Course 1" "course" page logged in as "teacher1"
    And I turn editing mode on
    Then the ".activity-availability.availabilityinfo" element should have a text contrast of at least 4.5:1
    And the ".availabilityinfo .editavailability a" element should have a text contrast of at least 4.5:1

  Scenario: Without a scheme the theme's grey box is left alone
    When I am on the "Course 1" "course" page logged in as "student1"
    Then the computed "background-color" of ".activity-availability.availabilityinfo" should be "rgb(233, 236, 239)"
    And the ".activity-availability.availabilityinfo" element should have a text contrast of at least 4.5:1
