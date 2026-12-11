-- The database of a site that ran the Novactive menu manager (novactive/ezmenumanagerbundle), as it is before this package is installed:
-- its two tables (menus without a scope, remote ids that may be empty, the content of a page only in the url "content:<id>"), and the
-- policies of the module `menu_manager` in the tables of Ibexa (only the columns the migrations of this package read or write).
-- Statements end with a semicolon at the end of a line.

CREATE TABLE menu_manager_menu (
    id INT AUTO_INCREMENT NOT NULL,
    name VARCHAR(255) NOT NULL,
    root_location_id INT DEFAULT NULL,
    type VARCHAR(255) DEFAULT NULL,
    remote_id VARCHAR(255) DEFAULT NULL,
    PRIMARY KEY(id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

CREATE TABLE menu_manager_menu_item (
    id INT AUTO_INCREMENT NOT NULL,
    menu_id INT DEFAULT NULL,
    parent_id INT DEFAULT NULL,
    name VARCHAR(255) DEFAULT NULL,
    url LONGTEXT DEFAULT NULL,
    target VARCHAR(255) DEFAULT NULL,
    position INT NOT NULL,
    options LONGTEXT NOT NULL,
    remote_id VARCHAR(255) DEFAULT NULL,
    type VARCHAR(255) NOT NULL,
    INDEX IDX_B041CA1ACCD7E912 (menu_id),
    INDEX IDX_B041CA1A727ACA70 (parent_id),
    PRIMARY KEY(id),
    CONSTRAINT FK_B041CA1ACCD7E912 FOREIGN KEY (menu_id) REFERENCES menu_manager_menu (id),
    CONSTRAINT FK_B041CA1A727ACA70 FOREIGN KEY (parent_id) REFERENCES menu_manager_menu_item (id)
) DEFAULT CHARACTER SET utf8mb4 COLLATE `utf8mb4_unicode_ci` ENGINE = InnoDB;

INSERT INTO menu_manager_menu (id, name, root_location_id, type, remote_id) VALUES
    (1, 'Main menu', 62, 'main', NULL),
    (2, 'Footer', 62, 'menu_footer', 'footer-remote'),
    (3, 'Main menu', 313, 'main', '');

INSERT INTO menu_manager_menu_item (id, menu_id, parent_id, name, url, target, position, options, remote_id, type) VALUES
    (1, 1, NULL, 'Home', '/', NULL, 0, '{}', NULL, 'menuitem'),
    (2, 1, NULL, 'About us', 'content:12', NULL, 1, '{}', NULL, 'contentmenuitem'),
    (3, 1, 2, 'Our team', 'content:184', NULL, 0, '{}', '', 'contentmenuitem'),
    (4, 1, NULL, 'Resources', NULL, NULL, 2, '{}', 'resources-remote', 'containermenuitem'),
    (5, 1, 4, 'Docs', 'https://docs.example.com', '_blank', 0, '{}', NULL, 'menuitem'),
    (6, 2, NULL, 'Legal', '/legal', NULL, 0, '{}', NULL, 'menuitem'),
    (7, 3, NULL, 'Accueil', '/', NULL, 0, '{}', NULL, 'menuitem');

CREATE TABLE ibexa_policy (
    id INT AUTO_INCREMENT NOT NULL,
    function_name VARCHAR(255) NOT NULL,
    module_name VARCHAR(255) NOT NULL,
    original_id INT NOT NULL DEFAULT 0,
    role_id INT NOT NULL,
    PRIMARY KEY(id)
) ENGINE = InnoDB;

CREATE TABLE ibexa_policy_limitation (
    id INT AUTO_INCREMENT NOT NULL,
    identifier VARCHAR(255) NOT NULL,
    policy_id INT NOT NULL,
    PRIMARY KEY(id)
) ENGINE = InnoDB;

CREATE TABLE ibexa_policy_limitation_value (
    id INT AUTO_INCREMENT NOT NULL,
    value VARCHAR(255) NOT NULL,
    limitation_id INT NOT NULL,
    PRIMARY KEY(id)
) ENGINE = InnoDB;

-- Role 1 (editors): the five functions of the old module. Role 2: one policy, limited to a section. Role 3: nothing of the menus.
INSERT INTO ibexa_policy (id, function_name, module_name, original_id, role_id) VALUES
    (1, 'list', 'menu_manager', 0, 1),
    (2, 'view', 'menu_manager', 0, 1),
    (3, 'new', 'menu_manager', 0, 1),
    (4, 'edit', 'menu_manager', 0, 1),
    (5, 'delete', 'menu_manager', 0, 1),
    (6, 'view', 'menu_manager', 0, 2),
    (7, 'read', 'content', 0, 3);

INSERT INTO ibexa_policy_limitation (id, identifier, policy_id) VALUES (1, 'Section', 6), (2, 'Section', 2);

INSERT INTO ibexa_policy_limitation_value (id, value, limitation_id) VALUES (1, '1', 1), (2, '1', 2);
