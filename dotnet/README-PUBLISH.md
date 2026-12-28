# Mehnat Se .NET 10 API — publishing

## Migration status
This is the first migration slice, not yet a full replacement for the PHP API. It currently includes health, course-list/course-detail, registration and login routes. Do not point the production Flutter app at it until the remaining PHP routes (profile/session middleware, enrollments, lectures/progress, payments/Razorpay, LiveKit, egress/recordings, blogs, services, contact and uploads) have been ported and tested.

The existing PHP API remains unchanged.

## Publish packages
GitHub Actions creates two self-contained packages:
- published-linux-x64.zip — Linux x64 hosting
- published-win-x64.zip — Windows x64 hosting

Download these from the workflow run's Artifacts section. Extract the ZIP contents as the deployed application directory. Do not upload the source project folder.

## Required environment variables
- MEHNATSE_DB_CONNECTION: MySQL connection string for the migrated database host. The app also supports the standard ASP.NET setting `ConnectionStrings__MehnatSe`.
- MEHNATSE_JWT_SECRET: at least 32 random bytes, kept private and consistent across API instances.

Example connection-string format (replace every placeholder on the hosting dashboard; never commit real credentials):
`Server=YOUR_DB_HOST;Port=3306;Database=YOUR_DATABASE;User ID=YOUR_DB_USER;Password=YOUR_NEW_DB_PASSWORD;Character Set=utf8mb4;`

**InfinityFree limitation:** the previously supplied InfinityFree free-plan MySQL host does not accept external connections. This connection string must point to the new MySQL host that allows remote connections. Do not use the InfinityFree host from an external .NET server.

The target host must support ASP.NET Core 10. For IIS, install the .NET 10 Hosting Bundle. For Linux, configure a reverse proxy (such as Nginx) to the Kestrel process and run the app as a service.

## Local publish
PowerShell:
dotnet publish dotnet/MehnatSe.Api/MehnatSe.Api.csproj -c Release -r win-x64 --self-contained true -o published/win-x64

Linux:
dotnet publish dotnet/MehnatSe.Api/MehnatSe.Api.csproj -c Release -r linux-x64 --self-contained true -o published/linux-x64

Never put database passwords, JWT secrets, Razorpay secrets, or LiveKit secrets in source control.
