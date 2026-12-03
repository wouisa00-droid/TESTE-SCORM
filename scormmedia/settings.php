<?php
defined('MOODLE_INTERNAL') || die();
if ($hassiteconfig) {
    $ADMIN->add('localplugins', new admin_externalpage('local_scormmedia',
        get_string('pluginname', 'local_scormmedia'),
        new moodle_url('/local/scormmedia/index.php')));
}
