<?php

/**
 * @category  Command
 * @package   Payever\Plugins
 * @author    payever GmbH <service@payever.de>
 * @copyright 2017-2026 payever GmbH
 * @license   MIT <https://opensource.org/licenses/MIT>
 * @link      https://docs.payever.org/api
 */

namespace Payever\Sdk\Plugins\Command;

use Payever\Sdk\Plugins\Http\MessageEntity\PluginCommandEntity;

interface PluginCommandExecutorInterface
{
    /**
     * @param PluginCommandEntity $command
     *
     * @return bool
     *
     * @throws \Exception when command could not be executed at the moment
     */
    public function executeCommand(PluginCommandEntity $command);
}
