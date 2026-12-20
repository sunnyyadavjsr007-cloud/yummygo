# Introduction — Store App (Flutter)

The Store App (project folder `restaurant/`, Flutter package `food_delivery_restaurant`) is the mobile counterpart to the web [Restaurant Panel](../../admin-panel/restaurant-panel-overview.md) — it lets a store/restaurant owner or staff member run their store from a phone instead of a browser.

## Overview

The Store App is built with Flutter to give store owners a native, on-the-go way to:

- Accept, prepare, and track orders in real time, including in-app order chat with customers
- Manage the store's menu, categories, and availability
- Take and manage table/dining bookings
- Discover and pair Bluetooth receipt/kitchen printers
- Track wallet balance and view analytics
- Manage staff accounts and permissions
- Run promotions and view/edit store settings

## Key Features

### 📦 Order Management
- Live incoming order feed with accept/reject actions
- Order detail and status progression (preparing, ready, picked up, etc.)
- In-app order chat with the customer
- Order notifications

### 🍽️ Menu & Store
- Menu item and category management
- Store info and operating status (open/closed)
- Dining booking management

### 🖨️ Operations
- Printer discovery and Bluetooth pairing for KOTs/receipts
- Promotions management
- Staff management (owner-level)

### 📊 Insights
- Analytics dashboard
- Wallet balance and transaction history

## Technical Architecture

The app is built using:

- **Flutter SDK** — cross-platform development (Android/iOS)
- **REST APIs** — backend communication with the same Admin Panel API used by the Customer and Delivery apps
- **Firebase** — phone-number authentication and push notifications (new order alerts)
- **Google Maps SDK** — used where store location/delivery-radius context is needed

## System Requirements

### For Store Owners/Staff

- Android 6.0 (API level 23) or higher
- iOS 13 or higher
- Active internet connection (WiFi or mobile data)

### For Developers

- Flutter 3.0 or higher
- Dart SDK 3.0 or higher
- Android Studio / VS Code with the Flutter extension
- Git for version control
- Google Maps API key
- Firebase project setup

## Next Steps

1. Review the [Prerequisites](./prerequisites.md)
2. Follow the [Installation Guide](./installation.md)
3. Configure the app using the [Configuration Guide](./configuration.md)

## Related Documentation

- [Flutter Setup Guide](../flutter-setup.md)
- [Admin Panel Integration](../../admin-panel/introduction.md)
- [Restaurant Panel Overview](../../admin-panel/restaurant-panel-overview.md) — the web equivalent of this app
- [Deployment Guide](./deployment.md)
