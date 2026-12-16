@local @local_annotator
Feature: Annotator governance, reading layer and study hub
  In order to use annotations safely in high stakes courses
  As an admin, teacher and student
  I need the layer to appear only where it is allowed

  Background:
    Given the following "courses" exist:
      | fullname         | shortname | format |
      | Kognitive Psych  | PSY301    | topics |
    And the following "users" exist:
      | username | firstname | lastname | email                |
      | teacher1 | Aris      | Weber    | teacher1@example.com |
      | student1 | Lena      | Müller   | student1@example.com |
    And the following "course enrolments" exist:
      | user     | course | role           |
      | teacher1 | PSY301 | editingteacher |
      | student1 | PSY301 | student        |
    And the following "activities" exist:
      | activity | name                 | course | idnumber | content                                                |
      | page     | Cognitive load       | PSY301 | page1    | <p>Working memory can hold only about 4 to 7 items.</p> |
      | quiz     | Midterm Prüfung      | PSY301 | quiz1    |                                                        |

  @javascript
  Scenario: Nothing appears while the plugin is switched off
    Given I am on the "Cognitive load" "page activity" page logged in as "student1"
    Then "Margin Studio" "button" should not exist

  @javascript
  Scenario: Students get the Margin Studio on pages but never on quizzes
    Given the following config values are set as admin:
      | sitemode      | course        | local_annotator |
      | coursedefault | collaborative | local_annotator |
    When I am on the "Cognitive load" "page activity" page logged in as "student1"
    Then "Margin Studio" "button" should exist
    And I am on the "Midterm Prüfung" "quiz activity" page
    And "Margin Studio" "button" should not exist

  @javascript
  Scenario: Opening the drawer shows the empty state and keyboard hint
    Given the following config values are set as admin:
      | sitemode      | course   | local_annotator |
      | coursedefault | personal | local_annotator |
    And I am on the "Cognitive load" "page activity" page logged in as "student1"
    When I click on "Margin Studio" "button"
    Then I should see "Select any text on this page to highlight it or add a note."
    And I should not see "Brainstorming" in the "#lannot-drawer" "css_element"

  Scenario: Teacher switches the course to collaborative brainstorming
    Given the following config values are set as admin:
      | sitemode | course | local_annotator |
    And I log in as "teacher1"
    And I am on "Kognitive Psych" course homepage
    When I navigate to "Annotator settings" in current page administration
    And I set the field "Annotator in this course" to "Collaborative brainstorming"
    And I press "Save changes"
    Then I should see "Changes saved"
    And I should see "Collaborative brainstorming" in the "Cognitive load" "table_row"

  Scenario: Students reach their study hub from the course
    Given the following config values are set as admin:
      | sitemode      | course   | local_annotator |
      | coursedefault | personal | local_annotator |
    When I am on the "Kognitive Psych" "course" page logged in as "student1"
    And I navigate to "Study hub" in current page administration
    Then I should see "No notes match."

  Scenario: Admin sees the setup assistant with the activation step flagged
    Given I log in as "admin"
    When I navigate to "Plugins > Local plugins > Annotator & Brainstorming Studio > Setup assistant" in site administration
    Then I should see "The plugin is switched off for the whole site."
    And I should see "Activation"
