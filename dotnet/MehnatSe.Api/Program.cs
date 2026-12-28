using System.Security.Cryptography;
using System.Text;
using System.Text.Json;
using MySqlConnector;

var builder = WebApplication.CreateBuilder(args);
var allowedOrigins = builder.Configuration.GetSection("Cors:AllowedOrigins").Get<string[]>()
    ?? ["https://mehnatse.com", "https://www.mehnatse.com"];
builder.Services.AddCors(options => options.AddPolicy("MehnatSe", policy =>
    policy.WithOrigins(allowedOrigins).AllowAnyHeader().AllowAnyMethod()));
var app = builder.Build();
app.UseCors("MehnatSe");

var configuredConnectionString = builder.Configuration.GetConnectionString("MehnatSe");
string? connectionString = !string.IsNullOrWhiteSpace(configuredConnectionString)
    ? configuredConnectionString
    : Environment.GetEnvironmentVariable("MEHNATSE_DB_CONNECTION");

var configuredJwtSecret = builder.Configuration["Jwt:Secret"];
string? jwtSecret = !string.IsNullOrWhiteSpace(configuredJwtSecret)
    ? configuredJwtSecret
    : Environment.GetEnvironmentVariable("MEHNATSE_JWT_SECRET");

MySqlConnection OpenDb()
{
    if (string.IsNullOrWhiteSpace(connectionString))
        throw new InvalidOperationException("Database connection is not configured.");
    var db = new MySqlConnection(connectionString);
    db.Open();
    return db;
}

string CreateToken(int userId, string userType, int sessionVersion)
{
    if (string.IsNullOrWhiteSpace(jwtSecret) || Encoding.UTF8.GetByteCount(jwtSecret) < 32)
        throw new InvalidOperationException("MEHNATSE_JWT_SECRET must contain at least 32 bytes.");
    static string B64(byte[] value) => Convert.ToBase64String(value).TrimEnd('=').Replace('+','-').Replace('/','_');
    var header = B64(Encoding.UTF8.GetBytes("{\"alg\":\"HS256\",\"typ\":\"SESSION\"}"));
    var payload = B64(JsonSerializer.SerializeToUtf8Bytes(new {
        user_id = userId, user_type = userType, session_version = sessionVersion,
        iat = DateTimeOffset.UtcNow.ToUnixTimeSeconds(),
        exp = DateTimeOffset.UtcNow.AddDays(30).ToUnixTimeSeconds()
    }));
    var unsigned = header + "." + payload;
    using var hmac = new HMACSHA256(Encoding.UTF8.GetBytes(jwtSecret));
    return unsigned + "." + B64(hmac.ComputeHash(Encoding.UTF8.GetBytes(unsigned)));
}

app.MapGet("/api/health", () => Results.Ok(new { success = true, service = "MehnatSe .NET API", runtime = ".NET 10" }));

app.MapGet("/api/getlistcourse.php", () =>
{
    try
    {
        using var db = OpenDb();
        using var cmd = new MySqlCommand("SELECT * FROM courses ORDER BY category, title", db);
        using var reader = cmd.ExecuteReader();
        var rows = new List<Dictionary<string, object?>>();
        while (reader.Read())
        {
            var row = new Dictionary<string, object?>();
            for (var i = 0; i < reader.FieldCount; i++)
                row[reader.GetName(i)] = reader.IsDBNull(i) ? null : reader.GetValue(i);
            rows.Add(row);
        }
        return Results.Json(rows);
    }
    catch (Exception ex)
    {
        app.Logger.LogError(ex, "Course list failed");
        return Results.Json(new { success = false, message = "Unable to load courses" }, statusCode: 500);
    }
});

app.MapGet("/api/get_single_course.php", (int? id) =>
{
    if (id is null or <= 0) return Results.BadRequest(new { error = "ID required" });
    try
    {
        using var db = OpenDb();
        using var cmd = new MySqlCommand("SELECT * FROM courses WHERE id = @id LIMIT 1", db);
        cmd.Parameters.AddWithValue("@id", id.Value);
        using var reader = cmd.ExecuteReader();
        if (!reader.Read()) return Results.NotFound(new { error = "Course not found" });
        var row = new Dictionary<string, object?>();
        for (var i = 0; i < reader.FieldCount; i++)
            row[reader.GetName(i)] = reader.IsDBNull(i) ? null : reader.GetValue(i);
        return Results.Json(row);
    }
    catch (Exception ex)
    {
        app.Logger.LogError(ex, "Course detail failed");
        return Results.Json(new { success = false, message = "Unable to load course" }, statusCode: 500);
    }
});

app.MapPost("/api/auth/register.php", (RegisterRequest request) =>
{
    if (string.IsNullOrWhiteSpace(request.Name) || request.Name.Trim().Length < 2 ||
        string.IsNullOrWhiteSpace(request.Email) || !request.Email.Contains('@') ||
        string.IsNullOrWhiteSpace(request.Mobile) || !System.Text.RegularExpressions.Regex.IsMatch(request.Mobile, "^[6-9][0-9]{9}$") ||
        string.IsNullOrWhiteSpace(request.Password) || request.Password.Length < 6)
        return Results.BadRequest(new { success = false, message = "Please provide valid registration details" });
    try
    {
        using var db = OpenDb();
        using (var check = new MySqlCommand("SELECT id FROM userregister WHERE email=@email OR mobile=@mobile LIMIT 1", db))
        {
            check.Parameters.AddWithValue("@email", request.Email.Trim());
            check.Parameters.AddWithValue("@mobile", request.Mobile.Trim());
            if (check.ExecuteScalar() is not null)
                return Results.Conflict(new { success = false, message = "Email or mobile already registered" });
        }
        var hash = BCrypt.Net.BCrypt.HashPassword(request.Password);
        using var insert = new MySqlCommand(@"INSERT INTO userregister(name,email,mobile,password,status,session_version,user_type)
            VALUES(@name,@email,@mobile,@password,1,1,'student'); SELECT LAST_INSERT_ID();", db);
        insert.Parameters.AddWithValue("@name", request.Name.Trim());
        insert.Parameters.AddWithValue("@email", request.Email.Trim());
        insert.Parameters.AddWithValue("@mobile", request.Mobile.Trim());
        insert.Parameters.AddWithValue("@password", hash);
        var id = Convert.ToInt32(insert.ExecuteScalar());
        return Results.Json(new {
            success = true, message = "Registration successful",
            token = CreateToken(id, "student", 1),
            user = new { id, name = request.Name.Trim(), email = request.Email.Trim(), mobile = request.Mobile.Trim(), user_type = "student" }
        }, statusCode: 201);
    }
    catch (Exception ex)
    {
        app.Logger.LogError(ex, "Registration failed");
        return Results.Json(new { success = false, message = "Registration failed" }, statusCode: 500);
    }
});

app.MapPost("/api/auth/userlogin.php", (LoginRequest request) =>
{
    var identifier = request.Identifier?.Trim();
    if (string.IsNullOrWhiteSpace(identifier) || string.IsNullOrEmpty(request.Password))
        return Results.BadRequest(new { success = false, message = "Email/mobile and password are required" });
    try
    {
        using var db = OpenDb();
        using var cmd = new MySqlCommand(@"SELECT id,name,email,mobile,password,status,session_version,user_type
            FROM userregister WHERE email=@identifier OR mobile=@identifier LIMIT 1", db);
        cmd.Parameters.AddWithValue("@identifier", identifier);
        using var reader = cmd.ExecuteReader();
        if (!reader.Read()) return Results.Json(new { success = false, message = "Invalid email/mobile or password" }, statusCode: 401);
        var id = reader.GetInt32(reader.GetOrdinal("id"));
        var name = reader.GetString(reader.GetOrdinal("name"));
        var email = reader.GetString(reader.GetOrdinal("email"));
        var mobile = reader.GetString(reader.GetOrdinal("mobile"));
        var passwordHash = reader.GetString(reader.GetOrdinal("password"));
        var status = Convert.ToInt32(reader["status"]);
        var sessionVersion = Convert.ToInt32(reader["session_version"]);
        var userType = reader["user_type"]?.ToString() ?? "student";
        reader.Close();
        if (status != 1) return Results.Json(new { success = false, message = "Your account is inactive" }, statusCode: 403);
        if (!BCrypt.Net.BCrypt.Verify(request.Password!, passwordHash))
            return Results.Json(new { success = false, message = "Invalid email/mobile or password" }, statusCode: 401);
        using var update = new MySqlCommand("UPDATE userregister SET session_version=session_version+1 WHERE id=@id AND status=1", db);
        update.Parameters.AddWithValue("@id", id);
        if (update.ExecuteNonQuery() != 1) return Results.Json(new { success = false, message = "Login failed" }, statusCode: 401);
        sessionVersion++;
        return Results.Ok(new {
            success = true, message = "Login successful",
            token = CreateToken(id, userType, sessionVersion),
            user = new { id, name, email, mobile, user_type = userType }
        });
    }
    catch (Exception ex)
    {
        app.Logger.LogError(ex, "Login failed");
        return Results.Json(new { success = false, message = "Login failed" }, statusCode: 500);
    }
});

app.Run();

record RegisterRequest(string Name, string Email, string Mobile, string Password);
record LoginRequest(string? Identifier, string? Password);
