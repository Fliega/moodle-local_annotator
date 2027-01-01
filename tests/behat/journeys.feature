@local @local_annotator @javascript
Feature: Notes stay with the people they were written for, and nothing typed gets lost
  In order to rely on my notes in a course with groups
  As a learner, tutor or teacher
  I need my texts to stay as I typed them and to be seen by the right people only

  Background:
    Given the following "courses" exist:
      | fullname         | shortname | format | groupmode |
      | Statistics A & B | STATAB    | topics | 1         |
    And the following "users" exist:
      | username | firstname | lastname | email             |
      | rahel    | Rahel     | Zimmerli | rahel@example.com |
      | tarek    | Tarek     | Haddad   | tarek@example.com |
      | ann      | Ann       | O'Brien  | ann@example.com   |
      | zoe      | Zoë       | Łukasik  | zoe@example.com   |
    And the following "course enrolments" exist:
      | user  | course | role           |
      | rahel | STATAB | editingteacher |
      | tarek | STATAB | teacher        |
      | ann   | STATAB | student        |
      | zoe   | STATAB | student        |
    And the following "groups" exist:
      | name          | course | idnumber | participation |
      | A lunch table | STATAB | LT       | 0             |
      | Lab 1         | STATAB | L1       | 1             |
      | Lab 2         | STATAB | L2       | 1             |
    And the following "group members" exist:
      | user  | group |
      | tarek | L1    |
      | ann   | L1    |
      | zoe   | L2    |
      | tarek | LT    |
      | ann   | LT    |
      | zoe   | LT    |
    And the following "activities" exist:
      | activity | name          | course | idnumber | content                                                                       |
      | page     | Small samples | STATAB | page1    | <p>🙂 A sample below thirty is small. 🙂 Significant means p&lt;0.05 here.</p> |
      | page     | Solutions     | STATAB | page2    | <p>All answers are here.</p>                                                  |
    And the following config values are set as admin:
      | sitemode      | course        | local_annotator |
      | coursedefault | collaborative | local_annotator |

  Scenario: A shared note reaches the own lab, not everybody at the lunch table
    Given I am on the "Small samples" "page activity" page logged in as "ann"
    And I select "Significant means p<0.05" in the reading layer
    And I click on "Share to brainstorming" "button" in the ".lannot-pop" "css_element"
    And I set the field "Note" to "Why p<0.05 & not n>30? 🙂"
    And I press "Post"
    And I should see "Why p<0.05 & not n>30? 🙂" in the "#lannot-drawer" "css_element"
    And I log out
    When I am on the "Small samples" "page activity" page logged in as "zoe"
    And I click on "Margin Studio" "button"
    And I click on "#lannot-tab-class" "css_element"
    Then I should not see "Why p<0.05" in the "#lannot-drawer" "css_element"
    And I log out
    And I am on the "Small samples" "page activity" page logged in as "tarek"
    And I click on "Margin Studio" "button"
    And I click on "#lannot-tab-class" "css_element"
    And I should see "Why p<0.05 & not n>30? 🙂" in the "#lannot-drawer" "css_element"
    And I click on "0 replies" "button" in the "#lannot-drawer" "css_element"
    And I set the field "Your reply" to "Because x<y"
    And I press "Reply"
    And I should see "Because x<y" in the ".lannot-replies" "css_element"
    And I reload the page
    And I should see "Significant means p<0.05" in the "mark.lannot-hl" "css_element"

  Scenario: A half-written note survives Escape and a look at another note
    Given the following "local_annotator > notes" exist:
      | user | activity | quoteexact     | notebody |
      | ann  | page1    | A sample below | Older    |
    And I am on the "Small samples" "page activity" page logged in as "ann"
    And I select "p<0.05" in the reading layer
    And I click on "Private note" "button" in the ".lannot-pop" "css_element"
    And I set the field "Note" to "Half a sentence"
    And I press the escape key
    And "Note" "field" should not exist
    When I click on "Edit" "button" in the "#lannot-drawer" "css_element"
    And the field "Note" matches value "Older"
    And I select "p<0.05" in the reading layer
    And I click on "Private note" "button" in the ".lannot-pop" "css_element"
    Then the field "Note" matches value "Half a sentence"

  Scenario: A teacher names a column of the workshop with a less-than sign
    Given I am on the "STATAB" "Course" page logged in as "rahel"
    And I navigate to "Brainstorming workshop" in current page administration
    And I press "New column"
    And I set the field "Column name" to "Significant (p<0.05) & open"
    And I click on "Save changes" "button" in the "New column" "dialogue"
    And I should see "Significant (p<0.05) & open"
    When I click on "Rename" "button" in the "//section[contains(., 'Significant (p<0.05)')] | //div[contains(@class, 'lannot-col') and contains(., 'Significant (p<0.05)')]" "xpath_element"
    Then the field "Column name" matches value "Significant (p<0.05) & open"

  Scenario: Notes of an activity that was hidden later do not count in the study hub
    Given the following "local_annotator > notes" exist:
      | user | activity | quoteexact  | notebody |
      | ann  | page1    | A sample    | 0 left   |
      | ann  | page2    | All answers | Later    |
    And I am on the "STATAB" "Course" page logged in as "ann"
    And I navigate to "Study hub" in current page administration
    And I should see "2 highlights and notes"
    And I log out
    And I am on the "Solutions" "page activity editing" page logged in as "rahel"
    And I set the following fields to these values:
      | Availability | Hide on course page |
    And I press "Save and return to course"
    And I log out
    When I am on the "STATAB" "Course" page logged in as "ann"
    And I navigate to "Study hub" in current page administration
    Then I should see "1 highlights and notes"
    And I should not see "All answers"
    And I set the field "Search" to "0"
    And I press "Filter"
    And I should see "0 left"
