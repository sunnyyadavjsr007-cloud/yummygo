# Welcome to **Hyperdash**

## The Real-Time Hyperdash Delivery Platform 🚀

Welcome to **Hyperdash**, a powerful and scalable **real-time delivery system** inspired by leading quick-commerce and food-delivery platforms.  
Built to connect customers, sellers, and admins on a unified ecosystem, **Hyperdash** enables **instant ordering**, **real-time tracking**, and **location-based delivery** — all optimized for speed, reliability, and user experience.

---

## What is Hyperdash?

**Hyperdash** is an advanced multi-role platform designed for **on-demand local delivery**.  
Whether it’s groceries, food, or daily essentials — customers can order in seconds, track their deliveries live, and receive items within minutes.

The ecosystem includes:

- 🧑‍💼 **Admin Panel (Laravel)** — Manage users, stores, orders, zones, and delivery operations.
- 🛍️ **Seller Panel (Laravel)** — Empower sellers to list products, track inventory, and manage orders in real time.
- 👨‍👩‍💻 **Customer Web (React)** — A fast, installable, location-based ordering experience with live delivery tracking.
  The storefront is a **React + Vite single-page app** that reads the Admin Panel API and ships as plain static files — no PHP, database or Node.js server is needed to host it. See [Customer Web](customer-web/introduction.md).
- 📱 **Customer App (Flutter)** — Mobile app for customers to browse products, place orders, and track deliveries on the go.
- 🚚 **Delivery App (Flutter)** — Dedicated app for delivery partners to manage assignments, navigate routes, and update order status.

---

## Why Choose Hyperdash?

We built **Hyperdash** to make **local deliveries smarter and faster**.  
Unlike generic delivery systems, Hyperdash focuses on **real-time updates**, **location accuracy**, and **scalability** — giving you full control and transparency.

Here’s what makes it special:

- ⚡ **Real-Time Tracking**: Customers can track orders minute-by-minute with live driver updates.
- 📦 **Instant Ordering Experience**: Designed for speed — place, confirm, and receive orders in record time.
- 📍 **Location-Based System**: Uses GPS to fetch nearby stores and optimize delivery routes.
- 🧩 **Multi-Role Architecture**: Admin, Seller, and Customer modules — each tailored to their workflow.
- 🔗 **Seamless Integration**: Laravel powers the backend APIs while the static React storefront gives customers a fast experience.
- 🛠️ **Scalable Design**: Built with flexibility to expand into multi-city or multi-vendor setups.

---

## Tech Stack Overview 🧠

- **Frontend (Customer Web):** React 19 + TypeScript + Vite + Tailwind CSS (static build, installable PWA)
- **Backend (Admin + Seller):** Laravel
- **Database:** MySQL
- **Realtime Updates:** WebSockets / Pusher (for order and delivery status)
- **Maps & Location:** Google Maps API (Geolocation, Places, and Distance Matrix)
- **Notifications:** Firebase Cloud Messaging (Push Notifications)

---

## Core Features at a Glance 💡

- 🔥 Real-time order management and delivery tracking
- 🧾 Dynamic product listing and variant management
- 💰 Automated pricing, discounts, and delivery charges
- 🗺️ Location-aware store and delivery radius system
- 🔔 Push notifications for order updates
- 📊 Powerful analytics and admin insights

---

## Built for Growth

Whether you’re launching in one city or scaling across regions, **Hyperdash** is built to grow with you.  
Its modular design and API-driven structure make it easy to integrate with new features, delivery partners, or third-party services.

---

## Getting Started

Ready to explore Hyperdash?  
Check out the next sections for installation, setup, and deployment guides for each module:

- [Admin & Seller Panel Setup](./admin-panel/introduction.md)
- [Customer App Setup](./mobile-apps/customer-app/introduction.md)
- [Delivery App Setup](./mobile-apps/delivery-app/introduction.md)

---

Need help or have questions?  
Open an issue on our GitHub repository or contact our support team.  
Let’s build the future of real-time local delivery together! 🛵💨

---

_Hyperdash — Deliver Faster. Smarter. Locally._
