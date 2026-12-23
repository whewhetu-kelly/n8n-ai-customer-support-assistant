<?php
// Copy this file to config.php and fill in your own values. Never commit config.php.
// Used by chat.php, poll.php and agent.php.
return [
    'n8n_base'       => 'http://localhost:5678/webhook',
    'secret'         => 'PASTE_THE_SAME_SECRET_YOU_SET_IN_N8N',
    'secret_header'  => 'X-Chat-Secret',
    'agent_password' => 'CHANGE_THIS_PASSWORD',
    'poll_limit'     => 40,    // chat page checks allowed per visitor per minute
    'timeout'        => 30,    // seconds to wait for n8n
];
