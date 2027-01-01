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

  @javascript
  Scenario: The button lies below the open course index of a phone
    Given the following config values are set as admin:
      | sitemode      | course   | local_annotator |
      | coursedefault | personal | local_annotator |
    And I log in as "student1"
    And I change window size to "390x844"
    And I am on the "Cognitive load" "page activity" page
    When I click on "Open course index" "button"
    Then the button of the Margin Studio should be covered
    And I click on "Close course index" "button"
    And I click on "Margin Studio" "button"
    And I should see "Select any text on this page to highlight it or add a note."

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

  @javascript
  Scenario: A note stays in its field when the session has ended
    Given the following config values are set as admin:
      | sitemode      | course   | local_annotator |
      | coursedefault | personal | local_annotator |
    And the following "local_annotator > notes" exist:
      | user     | activity | quoteexact     | notebody  |
      | student1 | page1    | Working memory | First try |
    And I am on the "Cognitive load" "page activity" page logged in as "student1"
    And I click on "Margin Studio" "button"
    And I click on "Edit" "button" in the "#lannot-drawer" "css_element"
    And I set the field "Note" to "A long thought"
    And the session of "student1" ends for the reading layer
    When I press "Save changes"
    Then I should see "You are no longer logged in" in the ".lannot-notice" "css_element"
    And I click on "Close" "button" in the ".lannot-notice" "css_element"
    And ".lannot-notice" "css_element" should not exist
    And the field "Note" matches value "A long thought"

  @javascript
  Scenario: A note that was started while another one is saved stays open
    Given the following config values are set as admin:
      | sitemode      | course   | local_annotator |
      | coursedefault | personal | local_annotator |
    And the following "local_annotator > notes" exist:
      | user     | activity | quoteexact     | notebody     |
      | student1 | page1    | Working memory | First note   |
      | student1 | page1    | Cognitive      | Second note  |
    And I am on the "Cognitive load" "page activity" page logged in as "student1"
    And I click on "Margin Studio" "button"
    And I click on "Edit" "button" in the "#lannot-drawer" "css_element"
    When I save the note and write "A new thought" in the note "Second note" before the reading layer has the reply
    Then the field "Note" matches value "A new thought"

  @javascript
  Scenario: A double click on a colour saves one highlight
    Given the following config values are set as admin:
      | sitemode      | course   | local_annotator |
      | coursedefault | personal | local_annotator |
    And I am on the "Cognitive load" "page activity" page logged in as "student1"
    When I select "Working memory" and click twice on a colour in the reading layer
    Then "mark.lannot-hl" "css_element" should exist
    And the reading layer should have 1 note

  @javascript
  Scenario: A double click on the button saves one reply
    Given the following config values are set as admin:
      | sitemode      | course        | local_annotator |
      | coursedefault | collaborative | local_annotator |
    And the following "local_annotator > notes" exist:
      | user     | activity | quoteexact     | notebody       | visibility |
      | teacher1 | page1    | Working memory | What is known? | prompt     |
    And I am on the "Cognitive load" "page activity" page logged in as "student1"
    And I click on "Margin Studio" "button"
    And I click on "Brainstorming" "button"
    And I click on "0 replies" "button"
    And I set the field "Your reply" to "Four to seven"
    When I click twice on "Reply" in the reading layer
    Then I should see "Four to seven" in the "#lannot-drawer" "css_element"
    And the reading layer should have 1 reply
