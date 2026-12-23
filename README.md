# MPP CONNECT

**Student Services and Facility Management System**  
UiTM Cawangan Selangor, Kampus Puncak Perdana

## 1. Project Overview

MPP CONNECT is a web-based platform developed to simplify student services and facility management at UiTM Cawangan Selangor, Kampus Puncak Perdana.

The system allows students to access services such as equipment booking, room booking, complaints and payment submissions. Administrators can manage applications, facilities, payments and announcements through an administrative dashboard.

## 2. Main Features

### Student Features
- View available equipment and facilities.
- Submit equipment booking applications.
- Submit room booking applications.
- Submit complaints and feedback.
- Check and complete payment submissions.
- Upload payment receipts.
- View announcements.

### Admin Features
- Secure admin login.
- Dashboard with system statistics.
- Manage equipment inventory.
- Manage equipment categories.
- Manage rooms and facilities.
- Review, approve or reject equipment bookings.
- Review, approve or reject room bookings.
- Manage student complaints.
- Create and manage announcements.
- Create and manage payment records.
- Verify or reject payment receipts.

## 3. Technologies Used

| Technology | Purpose |
|---|---|
| PHP | Backend development |
| MySQL | Database management |
| HTML5 | Web structure |
| CSS3 | Website styling |
| JavaScript | Interactive functionality |
| Bootstrap 5 | Responsive interface |
| Bootstrap Icons | Interface icons |
| PDO | Database connection |

## 4. System Requirements

- XAMPP
- Apache Web Server
- MySQL / MariaDB
- PHP 8.x
- Visual Studio Code
- Web Browser

## 5. Installation Guide

1. Install and open XAMPP.
2. Start Apache and MySQL.
3. Place the project folder inside:

   `C:\xampp\htdocs\`

4. Open phpMyAdmin:

   `http://localhost/phpmyadmin`

5. Create or import the database named:

   `mpp_connect`

6. Configure the database connection in:

   `config/database.php`

7. Open the project in your browser:

   `http://localhost/mpp-connect/`

## 6. Project Structure

```text
mpp-connect/
│
├── admin/
│   ├── dashboard.php
│   ├── inventory.php
│   ├── categories.php
│   ├── rooms.php
│   ├── item-bookings.php
│   ├── room-bookings.php
│   ├── complaints.php
│   ├── announcements.php
│   ├── payments.php
│   └── verify-payment.php
│
├── assets/
│   ├── css/
│   ├── js/
│   └── images/
│
├── config/
│   └── database.php
│
├── includes/
│   └── admin-sidebar.php
│
├── uploads/
│   └── payment-receipts/
│
├── index.php
├── admin-login.php
├── logout.php
├── equipment-booking.php
├── room-booking.php
├── complaint.php
├── payment.php
└── announcements.php
```

## 7. Database Tables

The system uses the following database tables:

1. `roles`
2. `users`
3. `item_categories`
4. `items`
5. `rooms`
6. `item_bookings`
7. `room_bookings`
8. `payments`
9. `payment_receipts`
10. `complaints`
11. `announcements`
12. `notifications`
13. `maintenance`
14. `inventory_logs`

## 8. Payment Workflow

1. Student submits a booking application.
2. Administrator reviews and approves the application.
3. Administrator creates a payment record.
4. Student accesses the payment page.
5. Student views the DuitNow QR code and payment amount.
6. Student uploads the payment receipt.
7. Administrator verifies or rejects the receipt.
8. Payment status is updated accordingly.

## 9. Security Features

- Session-based admin authentication.
- Password hashing.
- PDO prepared statements.
- CSRF protection for supported forms.
- Input validation and output escaping.
- Payment receipt file validation.
- Restricted access to uploaded payment receipts.

## 10. Project Information

**Project Name:** MPP CONNECT  
**Institution:** Universiti Teknologi MARA (UiTM)  
**Campus:** UiTM Cawangan Selangor, Kampus Puncak Perdana  
**Project Type:** Web-Based Student Services and Facility Management System  
**Development Environment:** XAMPP and Visual Studio Code

---

*MPP CONNECT – Connecting Students with Better Services.*