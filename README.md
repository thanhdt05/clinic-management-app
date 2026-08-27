# Clinic Management REST API

Clinic Management System REST API developed on Laravel, PostgreSQL 16, and Docker Compose.

---

## 1. Environment & System Versions

- Operating System: Ubuntu 24.04 LTS
- Docker Engine: 29.7.0 (or 24.x / 26.x / 27.x)
- Docker Compose: 5.3.1 (Docker Compose Plugin v2)
- PHP Version (Container): 8.4-cli
- Laravel Framework: 13.x (12.x / 13.x)
- Database: PostgreSQL 16
- Frontend: Vue 3 + Vite + TailwindCSS + PrimeVue

---

## 2. Environment Variables Explanation (.env)

- DB_CONNECTION=pgsql: Uses PostgreSQL database management system.
- DB_HOST=db: DB connection hostname within the Docker Compose network (db service).
- DB_PORT=5432: Default PostgreSQL connection port.
- DB_DATABASE=clinic_app: Application database name.
- DB_USERNAME=clinic: DB connection username.
- DB_PASSWORD=secret: DB connection password.
- EXAMINATION_FEE=100000: Default consultation fee (VND).
- PAYPAL_MODE=sandbox: PayPal API sandbox testing mode.
- PAYPAL_CLIENT_ID=your-sandbox-client-id: PayPal REST API Client ID (Sandbox integration).
- PAYPAL_CLIENT_SECRET=your-sandbox-client-secret: PayPal REST API Client Secret (Sandbox integration).
- PAYPAL_CURRENCY=USD: Default currency for transactions via PayPal.

---

## 3. Guide to Running the Application with Docker

### Step 1: Initialize Environment
Copy the environment configuration template:
```bash
cp .env.example .env
```

### Step 2: Build and Start Services
Build container images and start services (app, frontend, PostgreSQL db, db_test):
```bash
docker compose up -d --build
```

### Step 3: Generate App Key & Run Migrations / Seed
Run commands to generate the application key and initialize the database inside the app container:
```bash
docker compose exec app php artisan key:generate
docker compose exec app php artisan migrate --seed
```

### Step 4: Run Automated Test Suite
```bash
docker compose exec app php artisan test
```

### Step 5: Access the Application
- Backend REST API: http://localhost:8000/api
- Frontend Web App: http://localhost:5173
- Postman Collection: postman_collection.json (located in the project root directory)

---

## 4. System Architecture

The application follows the **Controller + Service** pattern (Architecture B) to keep Controllers lean (Lean Controller), centralize business logic within the Service layer, and ensure clear separation of concerns.

### Request / Response Flow

```text
CLIENT (Postman / Frontend)
  |
  v
ROUTE (routes/api.php)
  |
  v
MIDDLEWARE (auth:sanctum, throttle:api, EnsurePermission)
  |
  v
FORM REQUEST (Validation & Authorization)
  |
  v
CONTROLLER (Routing & Service Invocation)
  |
  v
SERVICE LAYER (Core Business Logic / DB Transactions / PayPal)
  |
  v
MODEL / ELOQUENT (PostgreSQL Interaction, Relationships, Scopes)
  |
  v
API RESOURCE (Format JSON Data Structure)
  |
  v
JSON RESPONSE (Envelope: success, message, data / errors, meta)
  |
  v
CLIENT
```

### Layer Responsibilities:
- Form Request: Handles all input validation logic, returning HTTP 422 with structured field error messages on failure.
- Controller: Acts as an HTTP dispatcher, keeping methods lean and free of heavy domain logic.
- Service Layer: Encapsulates domain logic, multi-step DB transactions, inventory locks, discount calculations, and third-party payment integration.
- API Resource: Standardizes the returned JSON payload, preventing sensitive attributes from leaking to clients.

### Appointment Schedule Conflict Rule

- Each appointment occupies a fixed 30-minute time slot.
- A doctor cannot have overlapping appointments.
- Cancelled appointments are excluded from conflict checks.
- Conflict validation is applied when creating or rescheduling an appointment.
- Adjacent appointments are allowed. For example, 09:00–09:30 and 09:30–10:00 do not conflict.
- A schedule conflict returns HTTP 422 with a validation error on `scheduled_at`.

### Example Conflict Cases:
- 09:00–09:30 (Confirmed) + 09:15–09:45 (New) -> Conflict (422)
- 09:00–09:30 (Confirmed) + 09:30–10:00 (New) -> No Conflict (Valid)
- 09:00–09:30 (Cancelled) + 09:15–09:45 (New) -> No Conflict (Valid)
- 09:00–09:30 (Confirmed) + 09:45–10:15 (New) -> No Conflict (Valid)

---

## 5. Global RBAC and Permission Caching

The system implements Global Role-Based Access Control (RBAC) designed for a single-clinic management system without external permission packages (such as Spatie).

### Database Schema (3 Catalog Tables + User Role Foreign Key):
1. roles: id, name (ADMIN, RECEPTIONIST, DOCTOR, PHARMACIST, CASHIER), display_name.
2. permissions: id, name (CONTROLLER.ACTION naming format, e.g., PATIENTS.CREATE, INVOICES.FINDALL), display_name.
3. role_permissions: role_id, permission_id (Foreign keys to roles and permissions with UNIQUE constraint).
4. users.role_id: Foreign key referencing the roles table.

### Middleware EnsurePermission Mechanism:
- Automatically extracts the `Controller@action` from the current route (e.g., `PatientController@store`).
- Resolves action names to standardized permission strings:
  - index -> FINDALL
  - store -> CREATE
  - show -> FINDONE
  - update -> UPDATE
  - destroy -> DELETE
  - adjustStock -> ADJUSTSTOCK
  - addItem -> ADDITEM
  - updateItem -> UPDATEITEM
  - removeItem -> REMOVEITEM
- Converts `PatientController@store` to `PATIENTS.CREATE`.
- Validates current user permissions using `$user->hasPermission('PATIENTS.CREATE')`. If unauthorized, responds with HTTP 403 Forbidden.

### Request-Level Permission Caching:
- In the User model, role permissions are loaded once and cached in-memory (`$cachedPermissions`) during the first permission check in a request lifecycle.
- Subsequent permission checks in the same request (Middleware, Services, Helpers) are evaluated directly from memory without querying the database again.

### Last Admin Protection Rule:
- The system enforces a business rule preventing the deactivation, deletion, or role change of the last remaining active Administrator in the system.

### Adding New Permissions via Data Migrations:
When new Controller actions are added, developers create idempotent data migrations instead of altering seeders:
```php
public function up(): void
{
    $permission = Permission::firstOrCreate([
        'name' => 'MEDICINES.LOWSTOCK',
    ], [
        'display_name' => 'View low stock medicine inventory',
    ]);

    $adminRole = Role::where('name', 'ADMIN')->first();
    $pharmacistRole = Role::where('name', 'PHARMACIST')->first();

    if ($adminRole) {
        $adminRole->permissions()->syncWithoutDetaching([$permission->id]);
    }
    if ($pharmacistRole) {
        $pharmacistRole->permissions()->syncWithoutDetaching([$permission->id]);
    }
}
```

---

## 6. PostgreSQL Schema, Constraints, Indexing, and Concurrency

### Constraints:
- Foreign Keys: Defined across users, doctors, specialties, appointments, examinations, prescriptions, prescription_items, invoices, and payments.
- Unique Constraints:
  - users.email: Unique across the entire user base.
  - doctors.user_id: One-to-one mapping ensuring a user has at most one doctor profile.
  - patients.code: Unique patient identifier (BN-xxxxxx / PAT-xxxx).
  - examinations.appointment_id: One appointment can generate at most one examination record.
  - prescription_items (prescription_id, medicine_id): Prevents duplicate entries of the same medicine in a single prescription.
- Check Constraints / Enums:
  - patients.gender: male, female, other.
  - appointments.status: scheduled, confirmed, cancelled, completed.
  - invoices.status: unpaid, paid, cancelled.
  - payments.status: pending, completed, failed, cancelled.
  - payments.method: paypal, visa.

### Indexing:
- B-Tree index on `patients.phone` to accelerate patient searches.
- Composite and single-column indexes on `appointments.scheduled_at`, `appointments.status`, `appointments.doctor_id`, and `appointments.patient_id` for optimized calendar filtering.

### Concurrency and Race-Condition Prevention:
- Uses `lockForUpdate()` during medicine inventory deduction (`medicines.stock`) to prevent race conditions and over-selling when multiple prescriptions are created concurrently.
- Uses `lockForUpdate()` when capturing PayPal orders to prevent double settlement and ensure atomic updates of invoice statuses.

---

## 7. Multi-step Business Database Transactions

All multi-step state transitions are wrapped within `DB::transaction()` blocks to guarantee atomicity and data consistency (ACID):

1. Examination Creation:
   - Validates that the appointment is in a confirmed (or valid) state.
   - Creates the examination record.
   - Automatically updates `appointments.status = 'completed'` within the same transaction.

2. Prescription Creation & Inventory Deduction:
   - Verifies active status of each medicine (`is_active = true`).
   - Locks medicine rows with `lockForUpdate()` and checks `stock >= quantity`.
   - If stock is insufficient, the transaction rolls back and returns HTTP 422.
   - If stock is sufficient, decrements inventory and persists `prescription_items`.

3. Prescription Item Update & Deletion:
   - When an item is removed from a prescription, the quantity is automatically restored to `medicines.stock`.
   - When an item quantity is updated, the difference is calculated to deduct or refund stock accordingly.

4. Invoicing and Payment Settlement:
   - Computes invoice total = Medicine Subtotal (quantity * unit price) + Consultation Fee (`EXAMINATION_FEE`) - Discount.
   - When a PayPal payment order is captured successfully, the total settled amount is calculated. If the settled amount satisfies the invoice total, the invoice is automatically transitioned to `paid`.

---

## 8. Preventing N+1 Query Issues (Eager Loading)

Eager loading is applied across all controllers using Eloquent `with()`:

- DoctorController@index / show:
  `Doctor::with(['user', 'specialty'])`
- AppointmentController@index / show:
  `Appointment::with(['patient', 'doctor.user', 'doctor.specialty'])`
- ExaminationController@show:
  `Examination::with(['appointment', 'doctor.user', 'patient', 'prescription.items.medicine', 'invoice.payments'])`
- PrescriptionController@show:
  `Prescription::with(['doctor.user', 'examination', 'items.medicine'])`
- InvoiceController@show:
  `Invoice::with(['examination.patient', 'examination.doctor.user', 'payments'])`

---

## 9. PayPal Integration & Security Guidelines

> [!WARNING]
> SANDBOX MODE ONLY - DO NOT USE REAL MONEY OR PRODUCTION CREDENTIALS
> This application is configured exclusively for PayPal Sandbox development. Never commit production API keys or real credit card information to the repository.

### Security Guidelines (Credential Protection)

- All PayPal API credentials (`PAYPAL_CLIENT_ID`, `PAYPAL_CLIENT_SECRET`) must be stored strictly inside your local `.env` file.
- Do not commit your `.env` file to version control. The `.gitignore` file is configured to exclude `.env`.
- The `.env.example` template provides placeholder values for developer setup.

---

### Step-by-Step PayPal Sandbox Setup

#### 1. Create a PayPal Developer App

1. Go to the PayPal Developer Dashboard: https://developer.paypal.com/
2. Log in or create a developer account.
3. In the sidebar under Sandbox, navigate to Apps & Credentials.
4. Click Create App.
5. Set the app type to Merchant or Platform, enter an app name, and select your sandbox business account.
6. Copy the generated Client ID and Secret into your local `.env` file:
   ```env
   PAYPAL_MODE=sandbox
   PAYPAL_CLIENT_ID=your-sandbox-client-id
   PAYPAL_CLIENT_SECRET=your-sandbox-client-secret
   PAYPAL_CURRENCY=USD
   ```

#### 2. Create Sandbox Accounts & Visa Test Cards

1. In the PayPal Developer Dashboard sidebar, go to Testing Tools > Sandbox Accounts.
2. Click Create Account to generate a Personal (Buyer) account or use the default sandbox buyer account.
3. To test Visa card payments (`method = "visa"`):
   - Open the returned `approval_url` on the PayPal hosted checkout page and select Pay with Debit or Credit Card (Visa).
   - Alternatively, generate test card numbers under Testing Tools > Credit Card Generator in the PayPal Developer Dashboard.
   - Do NOT use real credit card numbers under any circumstances.

---

### Payment API Workflow (PayPal & Visa)

1. Create Payment (`POST /api/invoices/{invoice}/payments`):
   - Accepts `method = "paypal"` or `method = "visa"`.
   - Generates a PayPal Order and returns an `approval_url` along with `order_id` and a `pending` payment record.

2. Approve Payment (Browser Authorization):
   - Copy the returned `approval_url` and paste it into a web browser.
   - Log in using any PayPal Sandbox Personal (Buyer) account (do NOT use the developer/merchant account that created the app).
   - Choose your preferred payment method (PayPal balance or Debit/Credit Card / Visa) and click Pay Now / Approve.
   - Note on PayPal Sandbox UI Behavior: The PayPal Sandbox Web UI may display browser console warnings (such as CORS or CSP telemetry errors) or fail to redirect automatically after approval. This is an expected behavior of the PayPal Sandbox web interface and does not impact backend API processing. Once you click approve on PayPal, proceed directly to Postman to execute the Capture request.

3. Capture Payment (`POST /api/payments/{payment}/capture`):
   - Captures the authorized PayPal transaction, marks the payment as `completed`, records `provider_capture_id`, and automatically updates the Invoice status to `paid` once the remaining total is settled.

---

## 10. API Rate Limiting

- Configured at 60 requests per minute per authenticated user or client IP address.
- Exceeding the threshold returns HTTP status code 429 (Too Many Requests) using the standardized response envelope.

---

## 11. Response Envelope and HTTP Status Matrix

### Success Response Format:
```json
{
  "success": true,
  "message": "Resource retrieved successfully.",
  "data": {
    "id": 1,
    "name": "..."
  }
}
```

Paginated collections include a `meta` block:
```json
{
  "success": true,
  "message": "List retrieved successfully.",
  "data": [...],
  "meta": {
    "current_page": 1,
    "last_page": 5,
    "per_page": 15,
    "total": 68
  }
}
```

### Error Response Format:
```json
{
  "success": false,
  "message": "Validation failed",
  "errors": {
    "email": ["The email has already been taken."]
  }
}
```

### HTTP Status Code Matrix:
- 200 OK: Read, update, delete, logout, adjust stock, or payment capture operations succeeded.
- 201 Created: Resource created successfully (User, Patient, Doctor, Appointment, Examination, Prescription, Invoice, Payment).
- 401 Unauthorized: Unauthenticated, invalid token, expired token, or deactivated user account.
- 403 Forbidden: Insufficient RBAC permissions.
- 404 Not Found: Resource not found.
- 422 Unprocessable Entity: Input validation failure, schedule conflict, insufficient medicine stock, or invalid business state transition.
- 429 Too Many Requests: Request frequency exceeded rate limit.
- 500 Internal Server Error: Unexpected server failure.