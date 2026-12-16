# tine PHP ui_config

Tab property
------

For example, when we want a new tab in the EditDialog instead of a new field in the same tab, we added like this in the ui_config (class VoluntaryServices_Model_VoluntaryTask):

~~~ php
self::FLD_APPLICANTS         => [
                self::LABEL                 => 'Applicants', // _('Applicants')
                self::TYPE                  => self::TYPE_RECORDS,
                self::CONFIG                => [
                    self::APP_NAME              => VoluntaryServices_Config::APP_NAME,
                    self::MODEL_NAME            => VoluntaryServices_Model_Applicant::MODEL_NAME_PART,
                    self::DEPENDENT_RECORDS     => true,
                    self::REF_ID_FIELD          => VoluntaryServices_Model_Applicant::FLD_TASK,
                ],
                self::UI_CONFIG             => [
                    'tab'                       => 'Applicants',
                ]
            ],
~~~

Switch or checkbox
------

Boolean fields can be shown as a switch or as a checkbox (`self::UI_CONFIG_SWITCH`):

* `true`: a switch. Use it for a state of the record that is turned on or off (active, enabled, visible, billable).
* `false`: a checkbox. Use it for a choice among several options (e.g. grants), a confirmation or an option of an
  action, and for nullable fields - a switch has no third state.
* not set: edit dialogs show a switch (the default of `Ext.form.Checkbox`), grids show "yes" / "no".

With the option, grids that edit the records (quickadd and picker grids, e.g. the positions of a sales document) show
the switch / checkbox instead of "yes" / "no", and a click on it toggles the value. The grid gets the events of an
edit (`beforeedit`, `validateedit`, `afteredit`), so it can prevent the change. Other grids (e.g. the main grid of a
module) show "yes" / "no".

~~~ php
self::FLD_ACTIVE                    => [
                self::LABEL                         => 'Active', // _('Active')
                self::TYPE                          => self::TYPE_BOOLEAN,
                self::DEFAULT_VAL                   => true,
                self::UI_CONFIG                     => [
                    self::UI_CONFIG_SWITCH              => true,
                ],
            ],
~~~

Jump to the record of a record field
------

Grids and detail panels show an icon in front of the title of a record field (`self::TYPE_RECORD` /
`self::TYPE_RECORDS`) that jumps to the record:

* click: opens its edit dialog, or shows it in its list (see `recordLinkAction` below)
* context menu: "Open <record>" or "Show in list of <records>" - the main screen of the model of the record, filtered
  to it (filter "<record> is <title>", which every main screen of a model with an api has). The action of a click
  comes first.

The icon is the icon of the model of the record. A copy of a record (a model with `denormalizationOf`, e.g. the customer
of a sales document) shows the icon of the original model and jumps to the original record.

The icon is shown if the record can be opened on its own: it has an edit dialog and a json api (`get<Model>`) and is
not a dependent record. In grids that edit their records, a click on the icon starts no editor. To switch the icon off
for a field, set `recordLink` to `false`:

~~~ php
self::FLD_CATEGORY                  => [
                self::LABEL                         => 'Category', // _('Category')
                self::TYPE                          => self::TYPE_RECORD,
                self::CONFIG                        => [
                    self::APP_NAME                      => Sales_Config::APP_NAME,
                    self::MODEL_NAME                    => Sales_Model_Document_Category::MODEL_NAME_PART,
                ],
                self::UI_CONFIG                     => [
                    'recordLink'                        => false,
                ],
            ],
~~~

The action of a click is `recordLinkAction`: `edit` (default) or `list`. It is set in the `uiconfig` of the field, or
in the `uiconfig` of the model of the record for all fields that point to it - the field wins:

~~~ php
// the model of the record: all fields that point to a contract show it in the list of contracts
self::UI_CONFIG => [
    'recordLinkAction' => 'list',
],

// a field: its click opens the contract
self::FLD_CONTRACT_ID => [
    ...
    self::UI_CONFIG => [
        'recordLinkAction' => 'edit',
    ],
],
~~~

The record picker of a field (edit dialog) gets an own button to open the selected record with `useEditPlugin`
(`recordEditPluginConfig` for its options, e.g. `allowCreateNew`). On a read-only field (e.g. a booked document) the
button still opens the record for editing (edit icon) - unless the dialog edits a local copy or the record says the
user has no edit grant (view icon).
