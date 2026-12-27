# UptimeWatch API Reference

## Conventions

- **Base URL (local development via Vite proxy):** `/api/v1`
- **Direct backend URL (local development):** `http://127.0.0.1:8000/api/v1`
- **Request headers:** Send `Accept: application/json` (and `Content-Type: application/json` for requests with a JSON body).
- **Response format:** All API responses return valid UTF-8 JSON (`Content-Type: application/json`).
- **Versioning:** All endpoints are prefixed with `/api/v1`.
- **Security:** API responses never expose database credentials, environment variables, application keys, or internal server configuration.

---

## Error Responses

Errors under `/api/v1/*` always return JSON with a `message` field:

| HTTP Status | Meaning | Example Body |
| --- | --- | --- |
| `404 Not Found` | Endpoint or resource does not exist | `{"message": "Resource not found."}` |
| `405 Method Not Allowed` | HTTP verb is not supported for the route | `{"message": "Method not allowed."}` |
| `401 Unauthorized` | Authentication required (future stages) | `{"message": "Unauthenticated."}` |
| `403 Forbidden` | Action not permitted (future stages) | `{"message": "This action is unauthorized."}` |
| `422 Unprocessable Entity` | Request validation failed | `{"message": "...", "errors": {...}}` |
| `500 Internal Server Error` | Unexpected server failure | `{"message": "An unexpected server error occurred."}` |

---

## Endpoints

### Health Check

Verifies that the UptimeWatch backend API is reachable and operational.

- **Method:** `GET`
- **Path:** `/api/v1/health`
- **Authentication:** None (public health check)

#### Example Request

```bash
curl -i -H "Accept: application/json" http://127.0.0.1:8000/api/v1/health
```

#### Success Response (`200 OK`)

```json
{
  "status": "ok",
  "application": "UptimeWatch",
  "version": "1.0.0"
}
```

#### Response Fields

| Field | Type | Description |
| --- | --- | --- |
| `status` | `string` | Operational status indicator (`"ok"` when healthy) |
| `application` | `string` | Application display name (`"UptimeWatch"`) |
| `version` | `string` | Semantic version of the application (`"1.0.0"`) |
