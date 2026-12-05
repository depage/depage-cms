<?php
/**
 * @file    framework/Tasks/TaskRunner.php
 *
 * cli entry point for the depage task runner.
 *
 * the task runner itself is provided by the composer package depage/tasks.
 * this file only wires it up with the depage-cms configuration: it reads
 * the config with the Depage\Runner, builds the database connection and
 * restricts the task notifications to the users that may edit the project
 * the task belongs to.
 *
 * usage:
 *   php framework/Tasks/TaskRunner.php -- --watch
 *   php framework/Tasks/TaskRunner.php -- --task-id <id>
 *
 * copyright (c) 2011-2024 Frank Hellenkamp [jonas@depage.net]
 *
 * @author    Frank Hellenkamp [jonas@depage.net]
 */

if (php_sapi_name() != 'cli') die();

require_once(__DIR__ . '/../../vendor/autoload.php');
require_once(__DIR__ . "/../Depage/Runner.php");

/**
 * @brief TaskRunner
 *
 * task runner for the depage-cms. the notifications are restricted to the
 * users that may edit the project the task belongs to, matching the
 * behaviour of the task runner that was part of the framework before the
 * move to composer packages.
 */
class CmsTaskRunner extends \Depage\Tasks\TaskRunner
{
    // {{{ canNotifyUser()
    /**
     * @brief canNotifyUser
     *
     * whether the given user should be notified about the running task.
     * the base class notifies every active user; here the notification is
     * restricted to the users that may edit the project the task belongs
     * to.
     *
     * @param \Depage\Auth\User $user user to check
     * @return bool
     **/
    protected function canNotifyUser($user): bool
    {
        if ($this->task->projectName &&
            (!is_callable([$user, "canEditProject"])
                || !$user->canEditProject($this->task->projectName)
            )
        ) {
            return false;
        }

        return true;
    }
    // }}}
}

$dp = new \Depage\Depage\Runner();
$options = $dp->conf;

$pdo = new \Depage\Db\Pdo (
    $options->db->dsn, // dsn
    $options->db->user, // user
    $options->db->password, // password
    [
        'prefix' => $options->db->prefix, // database prefix
    ]
);

$task_runner = new CmsTaskRunner($pdo);
$task_runner->start();

/* vim:set ft=php sw=4 sts=4 fdm=marker : */
