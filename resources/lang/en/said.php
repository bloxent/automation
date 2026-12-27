<?php

return [
    'minutes' => ':count min',
    'seconds' => ':count s',
    'subject' => ':server: automation',
    'why' => 'This mail comes from the rule “:rule” on the server “:server”.',
    'open' => 'Open the rules',
    'stopped_rights' => 'The rule switched itself off: :name may no longer do on this server what the rule does.',
    'stopped_often' => 'The rule switched itself off, because it ran more than :count times in an hour. Look why before you switch it on again.',
    'limit' => 'The rule has reached its limit (:count) and does nothing more for now.',
    'rest' => 'Nobody seems to use this server, so it will be stopped in :count min. You can keep it on under Automation. (Rule of the panel: “:rule”)',
];
