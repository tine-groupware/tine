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