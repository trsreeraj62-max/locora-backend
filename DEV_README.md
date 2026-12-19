# LOCORA Backend – Local Development Guide

This guide explains how to run, connect, and test the **LOCORA (Hidden Kerala)** Laravel REST API backend locally using **XAMPP + MySQL + Postman** and connect it to your separate **React + Vite** frontend.

> **Important Security Note:** The test accounts listed below are **only for local development** (`APP_ENV=local`). **Never** seed or use these sample credentials in a live/production server.

---

## 1. Local Development Test Accounts

After running `php artisan db:seed`, these four accounts are available in MySQL (`locora_db`):

| Role | Email | Password | Permissions |
|---|---|---|---|
| **Visitor** | `visitor@locora.test` | `Visitor@123` | Browse verified places/events, confirm visits, write/edit/delete own reviews, save places, plan trips |
| **Local Contributor** | `contributor@locora.test` | `Contributor@123` | Everything Visitor can do + submit places, businesses, events, photos, and verification evidence |
| **Moderator** | `moderator@locora.test` | `Moderator@123` | Everything Contributor can do + approve/reject/re-verify places & events, view verification history, moderate reviews |
| **Administrator** | `admin@locora.test` | `Admin@123` | Full access: admin dashboard stats, user/role/status management, categories CRUD, reports, moderators |

---

## 2. Running the Backend Locally (Windows + XAMPP)

1. Start **MySQL** (and Apache if using phpMyAdmin) in the **XAMPP Control Panel**.
2. Open a terminal inside `D:\xampp\htdocs\locora-backend` and run:

```powershell
# Run database migrations on MySQL (locora_db)
php artisan migrate

# Seed roles, test accounts, categories, and sample Kerala data
php artisan db:seed

# Create storage symlink (already done once; safe to re-check)
php artisan storage:link

# Start the Laravel API server on http://127.0.0.1:8000
php artisan serve
```

---

## 3. Connecting Your Separate React + Vite Frontend

Your React frontend (`D:\xampp\htdocs\locora-frontend`) already uses:
- `VITE_API_URL=http://127.0.0.1:8000/api`
- CORS in `config/cors.php` allows `http://localhost:5173` and `http://127.0.0.1:5173` by default.

When logging in from React, save the returned `token` and attach it on every protected Axios request:

```js
api.defaults.headers.common['Authorization'] = `Bearer ${token}`
```

Or using an Axios request interceptor reading from `localStorage.getItem('locora_token')`.

---

## 4. Standard JSON Response Format

**Success:**
```json
{
  "success": true,
  "message": "Places retrieved successfully.",
  "data": [],
  "meta": {
    "current_page": 1,
    "last_page": 1,
    "per_page": 12,
    "total": 10
  }
}
```

**Error:**
```json
{
  "success": false,
  "message": "Validation failed.",
  "errors": {
    "email": ["The email has already been taken."]
  }
}
```

---

## 5. Testing with Postman (Quick Walkthrough)

Always add these headers in Postman:
- `Accept: application/json`
- `Content-Type: application/json` (except when uploading files — use `form-data`)

### Step 1: Check API Health
- `GET http://127.0.0.1:8000/api/health`

### Step 2: Log In & Copy Bearer Token
- `POST http://127.0.0.1:8000/api/auth/login`
- Body (raw JSON):
  ```json
  {
    "email": "admin@locora.test",
    "password": "Admin@123"
  }
  ```
- Copy `data.token` from the response.
- In Postman, go to **Authorization** → **Type: Bearer Token** → paste the token.

### Step 3: Try Core Endpoints
- **Me:** `GET /api/auth/me`
- **Public Places (with filters & search):**
  - `GET /api/places`
  - `GET /api/places?district=Idukki&sort=rating`
  - `GET /api/places?listing_type=business`
  - `GET /api/places?lat=10.0261&lng=76.3085&radius=50&sort=distance`
  - `GET /api/places/map`
- **Events:** `GET /api/events?status=upcoming` (also `ongoing`, `past`, `recommended=true`)
- **Saved Places:** `POST /api/saved-places` `{ "place_id": 1 }` → `GET /api/saved-places`
- **Trips:** `POST /api/trips` → `POST /api/trips/{id}/places` → `GET /api/trips/{id}/export`
- **Contributions (Contributor token):** `GET /api/contributions`
- **Moderator Queue (Moderator/Admin token):** `GET /api/moderator/submissions?status=pending`
- **Admin Dashboard (Admin token):** `GET /api/admin/dashboard`
- **Logout (revokes token):** `POST /api/auth/logout`

---

## 6. Running Automated Tests

```powershell
php artisan test
```

> **Note about `gd` extension:** Your XAMPP PHP currently has `fileinfo` and `exif` enabled (image uploads work fine), but `gd` is disabled. Enable `extension=gd` in `D:\xampp\php\php.ini` only if you later want server-side image resizing or `UploadedFile::fake()->image()` tests.
