/* Run once after the base schema. Allows a BCrypt hash in the legacy admin login table. */
IF COL_LENGTH(N'dbo.login', N'password') IS NOT NULL
    ALTER TABLE dbo.login ALTER COLUMN password nvarchar(255) NULL;
GO
