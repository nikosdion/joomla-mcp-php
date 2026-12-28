# What the Joomla API cannot do, and what it needs help with

We read the source code of Joomla 5.4 and 6.2 and tried all of these on test sites. Don't pick up the first two again unless
Joomla changes the code named here.

### Plugin options cannot be changed

`plugins_update` only offers the state, order and access level of a plugin. It fails for plugins which have required options,
such as `content/joomla`, `authentication/ldap` and `system/schemaorg`.

**Why:** `PluginsController::edit()` in `api/components/com_plugins` refuses every field but `enabled`, `access` and
`ordering`. It then validates the whole form with the options as a JSON string instead of an array, so that required options
look empty. `v1/config/{component}` only works for components.

**How to apply:** do not add a `params` argument. It would take a plugin of our own on the site.

### Private messages cannot be trashed or changed

There is no `messages_update` and no `messages_trash`. `messages_delete` deletes at once.

**Why:** `MessageModel::save()` in `administrator/components/com_messages` never loads the existing message, and its form has
neither the ID nor the state. Every `PATCH`, even one with only `state`, sends a new message to the recipient.

**How to apply:** do not add these tools back.

### Updating Joomla takes a script outside the API

`joomlaupdate_install` runs `administrator/components/com_joomlaupdate/extract.php` between `prepareUpdate` and
`finalizeUpdate`. All of it needs Automated Updates to be on, and the `update_token` option of `com_joomlaupdate`.

**Why:** Joomla made these requests for the update service of joomla.org. They answer 404 to everyone while Automated Updates
are off. Turning them on makes the site register with that service.

**How to apply:** do not turn Automated Updates on for the user, and do not write `autoupdate_status` to avoid registering;
only the tests do that. Test every change with an older version of Joomla, see `tests/integration/README.md`.

### Joomla forgets what a PATCH leaves out

Template styles lose their menu items (`assigned`), modules theirs, and fields their categories.

**Why:** the API only fills in the columns of the record's own table. The models take a missing relation as an empty one.

**How to apply:** when an update tool is for a record with relations stored elsewhere, read them first and send them back. Add
a test which changes something unrelated.
