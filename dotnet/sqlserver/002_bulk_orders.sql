/*
  Run this once against the MehnatSe SQL Server database after importing
  MehnatSe_SQLServer.sql. Required by the .NET 10 bulk-checkout endpoints.
*/
IF OBJECT_ID(N'dbo.bulk_orders', N'U') IS NULL
BEGIN
    CREATE TABLE dbo.bulk_orders
    (
        id bigint IDENTITY(1,1) NOT NULL CONSTRAINT PK_bulk_orders PRIMARY KEY,
        user_id bigint NOT NULL,
        order_id nvarchar(100) NOT NULL,
        course_ids_json nvarchar(max) NOT NULL,
        amount_paise bigint NOT NULL,
        currency nvarchar(3) NOT NULL CONSTRAINT DF_bulk_orders_currency DEFAULT (N'INR'),
        payment_id nvarchar(100) NULL,
        payment_status nvarchar(10) NOT NULL CONSTRAINT DF_bulk_orders_status DEFAULT (N'pending'),
        created_at datetime2(0) NOT NULL CONSTRAINT DF_bulk_orders_created DEFAULT (SYSUTCDATETIME()),
        updated_at datetime2(0) NOT NULL CONSTRAINT DF_bulk_orders_updated DEFAULT (SYSUTCDATETIME()),
        CONSTRAINT UQ_bulk_orders_order_id UNIQUE(order_id),
        CONSTRAINT CK_bulk_orders_status CHECK(payment_status IN (N'pending',N'paid',N'failed')),
        CONSTRAINT CK_bulk_orders_amount CHECK(amount_paise > 0),
        CONSTRAINT CK_bulk_orders_json CHECK(ISJSON(course_ids_json)=1)
    );
    CREATE INDEX IX_bulk_orders_user_id ON dbo.bulk_orders(user_id);
END;
GO

/* Prevent duplicate order IDs if the source database currently has none. */
IF NOT EXISTS (SELECT 1 FROM sys.indexes WHERE object_id=OBJECT_ID(N'dbo.payments') AND name=N'UQ_payments_order_id')
    CREATE UNIQUE INDEX UQ_payments_order_id ON dbo.payments(order_id);
GO
