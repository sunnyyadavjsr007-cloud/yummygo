# Google Cloud Setup

This guide provides step-by-step instructions on setting up Google Cloud services required for the Admin Panel, specifically for Google Maps functionality.

## Prerequisites

To ensure that Google Maps work properly within the Admin Panel and Website, you must enable the following keys/APIs in your Google Cloud Project:

- **Places API (New)**
- **Geocoding API** (Required for address conversion)
- **Maps JavaScript API** (Required for displaying maps)

## Step-by-Step Setup

### 1. Enable Google Billing Account

To use Google Maps Platform APIs, you must have a valid billing account enabled on your Google Cloud project.

![Enable Billing Account](../images/image-1-1.png)

Make sure your billing is active before proceeding.

### 2. Enable Required APIs

Before creating keys, you need to enable the specific Google Maps services.

1.  Navigate to **APIs & Services** -> **Library** in the Google Cloud Console.
2.  Search for and **enable** the following APIs one by one:
    - **Places API (New)**
    - **Geocoding API**
    - **Maps JavaScript API**

![Enable APIs in Library](../images/image-5-1.png)

### 3. Create and Configure API Keys

1.  Go to the [Google Cloud Console](https://console.cloud.google.com/).
2.  Navigate to **APIs & Services** -> **Credentials**.
3.  Click **Credentials** -> **API key**.
4.  Select the newly created key to configure it.

Check if the key is restricted to specific domains.

### 4. Add API Key to Admin Panel

Once you have your Google Maps API Key:

1.  Login to your **Admin Panel**.
2.  Navigate to **Settings** -> **Map Settings**.
3.  Paste your key into the **Google Maps API Key** field.
4.  While you're there, also set the **Default Delivery Radius** and **Default Storefront Location** (name, latitude, longitude) used to prefill the storefront location popup.
5.  Click **Save Map Settings**.

![Map & Location Settings](../images/maps-settings.png)

### 5. Verification

After updating the settings:

1.  Check if Google Maps loads correctly in the Admin Panel or Customer Website.
2.  If the map does not load, verify:
    - Are the **Maps JavaScript API**, **Places API**, and **Geocoding API** enabled?
    - Are there any **Domain Restrictions** on the API Key blocking the request?

If you encounter issues, revisit the **Credentials** page in Google Cloud Console to ensure no restrictions are blocking your current domain.

## Next Steps

Once you have all prerequisites installed and configured, proceed to the [Installation](./installation.md) guide for step-by-step instructions on setting up the Admin Panel.
