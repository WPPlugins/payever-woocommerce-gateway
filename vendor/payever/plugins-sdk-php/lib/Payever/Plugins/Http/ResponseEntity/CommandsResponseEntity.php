<?php

/**
 * @category  ResponseEntity
 * @package   Payever\Plugins
 * @author    payever GmbH <service@payever.de>
 * @copyright 2017-2026 payever GmbH
 * @license   MIT <https://opensource.org/licenses/MIT>
 * @link      https://docs.payever.org/api
 */

namespace Payever\Sdk\Plugins\Http\ResponseEntity;

use Payever\Sdk\Core\Http\ResponseEntity;
use Payever\Sdk\Plugins\Http\MessageEntity\PluginCommandEntity;

class CommandsResponseEntity extends ResponseEntity
{
    /** @var PluginCommandEntity[] */
    protected $commands = [];

    /**
     * @inheritDoc
     */
    public function load($data)
    {
        if (is_array($data)) {
            foreach ($data as $plainCommand) {
                $this->commands[] = new PluginCommandEntity($plainCommand);
            }
        }
    }

    /**
     * @return PluginCommandEntity[]
     */
    public function getCommands()
    {
        return $this->commands;
    }
}
