-- The tables of a new blog, as of version 1.0. migrate.php adds what is newer.
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(40) NOT NULL UNIQUE, display_name VARCHAR(40) NOT NULL,
  email VARCHAR(190) NOT NULL,
  password VARCHAR(255) NOT NULL,
  title VARCHAR(60) NOT NULL DEFAULT 'Administrator',
  signature TEXT, bio TEXT, location VARCHAR(60) NOT NULL DEFAULT '',
  avatar_type ENUM('none','gravatar','upload') NOT NULL DEFAULT 'none',
  avatar_file VARCHAR(80) NOT NULL DEFAULT '',
  gravatar_email VARCHAR(190) NOT NULL DEFAULT '',
  rep TINYINT UNSIGNED NOT NULL DEFAULT 5, created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE settings (name VARCHAR(64) PRIMARY KEY,
  value MEDIUMTEXT NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    COLLATE=utf8mb4_unicode_ci;
CREATE TABLE categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, name VARCHAR(60) NOT NULL,
  slug VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL DEFAULT '', position INT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE posts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
  category_id INT UNSIGNED NULL,
  title VARCHAR(200) NOT NULL, slug VARCHAR(190) NOT NULL UNIQUE,
  body MEDIUMTEXT NOT NULL, excerpt VARCHAR(500) NOT NULL DEFAULT '',
  status ENUM('draft','published') NOT NULL DEFAULT 'draft',
  sticky TINYINT(1) NOT NULL DEFAULT 0,
  comment_mode ENUM('default','open','closed','hidden') NOT NULL DEFAULT
    'default', show_sig TINYINT(1) NOT NULL DEFAULT 1,
  views INT UNSIGNED NOT NULL DEFAULT 0, published_at DATETIME NOT NULL,
  created_at DATETIME NOT NULL, edited_at DATETIME NULL,
  KEY live (status, published_at), KEY cat (category_id),
  FOREIGN KEY (user_id) REFERENCES users(id),
  FOREIGN KEY (category_id) REFERENCES categories(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE post_tags (
  post_id INT UNSIGNED NOT NULL, slug VARCHAR(60) NOT NULL,
  name VARCHAR(40) NOT NULL, PRIMARY KEY (post_id, slug), KEY slug (slug),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE comments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, post_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  author VARCHAR(40) NOT NULL, email VARCHAR(190) NOT NULL DEFAULT '',
  body TEXT NOT NULL,
  status ENUM('pending','approved','spam') NOT NULL DEFAULT 'pending',
  ip VARCHAR(45) NOT NULL DEFAULT '', created_at DATETIME NOT NULL,
  KEY post (post_id, status, id), KEY status (status, id), KEY email (email),
  KEY ip (ip, created_at),
  FOREIGN KEY (post_id) REFERENCES posts(id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE polls (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, question VARCHAR(200) NOT NULL,
  multiple TINYINT(1) NOT NULL DEFAULT 0,
  in_sidebar TINYINT(1) NOT NULL DEFAULT 0, closes_at DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE poll_options (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, poll_id INT UNSIGNED NOT NULL,
  label VARCHAR(120) NOT NULL,
  votes INT UNSIGNED NOT NULL DEFAULT 0, position INT NOT NULL DEFAULT 0,
  FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE poll_votes (
  poll_id INT UNSIGNED NOT NULL, voter CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL, PRIMARY KEY (poll_id, voter),
  FOREIGN KEY (poll_id) REFERENCES polls(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE media (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  file VARCHAR(80) NOT NULL UNIQUE, original VARCHAR(190) NOT NULL,
  mime VARCHAR(40) NOT NULL,
  size INT UNSIGNED NOT NULL, width INT UNSIGNED NOT NULL,
  height INT UNSIGNED NOT NULL, created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE custom_tags (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, tag VARCHAR(20) NOT NULL UNIQUE,
  label VARCHAR(60) NOT NULL, html TEXT NOT NULL,
  takes_option TINYINT(1) NOT NULL DEFAULT 0,
  is_block TINYINT(1) NOT NULL DEFAULT 0,
  in_comments TINYINT(1) NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE online (visitor CHAR(64) PRIMARY KEY, user_id INT UNSIGNED NULL,
  seen DATETIME NOT NULL,
  KEY seen (seen)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
    COLLATE=utf8mb4_unicode_ci;
CREATE TABLE login_attempts (id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  visitor CHAR(64) NOT NULL, tried_at DATETIME NOT NULL, KEY v (visitor,
  tried_at)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
