<?php

// Manifold Bot: the panel accounts one bot service is made of. A service sold for two
// people is two accounts on the panel (two WireGuard peers, two OpenVPN logins); the bot
// keeps them under the service's username, which is also the first account's name.
return [
    'create' => <<<SQL
        id INT(10) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        code_panel varchar(200) NOT NULL,
        service varchar(300) NOT NULL,
        email varchar(300) NOT NULL,
        position INT(4) NOT NULL DEFAULT 1,
        sub_id varchar(200) NULL,
        sub_url TEXT NULL,
        volume_mode varchar(20) NOT NULL DEFAULT 'each',
        created_at INT(11) NOT NULL DEFAULT 0,
        KEY panel_service (code_panel, service(190)),
        KEY panel_email (code_panel, email(190))
        SQL,
];
