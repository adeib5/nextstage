CREATE DATABASE IF NOT EXISTS game_backlog
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE game_backlog;

CREATE TABLE IF NOT EXISTS games (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(100) NOT NULL,
    platform VARCHAR(50) NOT NULL,
    status ENUM('Wishlist', 'Playing', 'Completed') NOT NULL DEFAULT 'Wishlist',
    rating INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

INSERT INTO games (title, platform, status, rating)
SELECT 'Elden Ring', 'PS5', 'Completed', 10
WHERE NOT EXISTS (SELECT 1 FROM games WHERE title = 'Elden Ring' AND platform = 'PS5');

INSERT INTO games (title, platform, status, rating)
SELECT 'Stardew Valley', 'Mobile', 'Playing', 9
WHERE NOT EXISTS (SELECT 1 FROM games WHERE title = 'Stardew Valley' AND platform = 'Mobile');

INSERT INTO games (title, platform, status, rating)
SELECT 'Hollow Knight', 'PC', 'Playing', 9
WHERE NOT EXISTS (SELECT 1 FROM games WHERE title = 'Hollow Knight' AND platform = 'PC');

INSERT INTO games (title, platform, status, rating)
SELECT 'The Legend of Zelda: Tears of the Kingdom', 'Nintendo Switch', 'Wishlist', 0
WHERE NOT EXISTS (SELECT 1 FROM games WHERE title = 'The Legend of Zelda: Tears of the Kingdom' AND platform = 'Nintendo Switch');
