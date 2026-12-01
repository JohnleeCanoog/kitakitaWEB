-- KitaKita update 6: profile pictures. Only the random file name is stored; the file is in storage/app/private/uploads/avatars.
ALTER TABLE users
  ADD COLUMN IF NOT EXISTS avatar_name VARCHAR(100) NULL;
