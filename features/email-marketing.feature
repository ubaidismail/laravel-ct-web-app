Feature: Email marketing and campaign management
  The email marketing workspace is part of the existing admin Filament panel.
  Authorized users can manage audiences and campaigns without gaining access to
  other admin features.

  Scenario: Navigate the marketing workspace
    Given an authorized user opens the admin dashboard
    Then the shared sidebar shows overview, contacts, imports, custom properties, segments, templates, campaigns, and settings under "Email Marketing"
    And marketing pages use the existing portal theme and panel

  Scenario: Grant marketing access without granting other admin access
    Given an admin allows the customer role to use email marketing
    When a customer opens an authorized marketing page
    Then the customer can use marketing features
    And the customer cannot access non-marketing admin pages

  Scenario: Map and validate a CSV contact import
    Given an authorized user uploads a CSV with contact columns
    When they map the email, name, company, tags, and custom property columns
    Then valid contacts are imported with consent evidence
    And a full-name column populates first_name when no separate first-name column is mapped
    And duplicate, suppressed, and invalid rows are reported without restoring opt-outs

  Scenario: Import an Excel contact workbook
    Given an authorized user uploads an .xlsx workbook
    When they map a worksheet column to Email and contact properties
    Then the valid rows are imported
    And invalid records are available in the import history

  Scenario: Manage contact properties and tags
    Given custom contact property definitions exist
    When an authorized user edits a contact
    Then the user can search, filter, tag, and update the contact properties
    And subscription and consent status remain visible

  Scenario: Build a dynamic segment with AND conditions
    Given subscribed contacts have industry and custom property values
    When a segment matches all configured conditions
    Then only contacts matching every condition are included
    And the current matching count is displayed

  Scenario: Build an OR segment and a static audience
    Given a segment matches any configured condition
    When another segment has explicit contact membership
    Then both segments can be saved and reused
    And opted-out or suppressed contacts are excluded from both audiences
    And segments can be soft-deleted and restored without breaking campaigns that already use them

  Scenario: Design and preview a reusable email template
    Given an authorized user edits a marketing template
    When they compose the subject and content or generate a draft from an AI prompt
    Then the editable template saves the subject and email content together
    And desktop and mobile previews are available in the template editor
    And templates can be soft-deleted and restored without breaking existing campaigns

  Scenario: Personalize and test a campaign
    Given a campaign uses a saved audience and email template
    When the user selects an email template and configures sender details
    Then the estimated recipient count is shown
    And the selected template can be previewed for desktop and mobile
    And the user enters the email address that should receive a test email
    And the test email is sent only to that address before scheduling

  Scenario: Import existing customers as marketing contacts
    Given existing customer accounts have email addresses
    When an authorized user confirms those customers have marketing email permission
    Then valid customers are added to the marketing contacts list
    And opted-out or suppressed addresses are not restored

  Scenario: Queue an immediate campaign without blocking the browser request
    Given an authorized user reviews the campaign audience and settings
    When they confirm an immediate send
    Then recipients are snapshotted and processed by background queue jobs
    And duplicate queue execution does not create duplicate campaign recipients

  Scenario: Schedule or cancel a campaign
    Given a campaign is scheduled for a future date
    When the scheduled time arrives
    Then queued recipient batches become eligible for delivery
    And the user can cancel the campaign before it is sent

  Scenario: Enforce the configured daily send limit
    Given an SMTP channel has a configured daily limit
    When the remaining quota is exhausted
    Then sending pauses without exceeding the limit
    And queued recipients can be resumed later
    And up to 100 emails can be processed through queued recipient batches per day when the limit is 100

  Scenario: Unsubscribe and suppress a bounced address
    Given a contact receives a campaign with one-click unsubscribe headers
    When the contact opts out or a provider reports a bounce
    Then the contact is added to the global suppression list
    And future campaigns exclude that address

  Scenario: Review campaign delivery and engagement
    Given a campaign has been sent
    When provider callbacks and tracking events are received
    Then analytics report recipients, accepted, delivered, bounced, opens, clicks, and unsubscribes
    And SMTP acceptance is not misrepresented as confirmed inbox delivery
