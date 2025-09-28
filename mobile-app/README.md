# Support Agent Mobile App

Cross-platform Expo app that registers support agents for push notifications and receives alerts whenever a new visitor message hits the WordPress chatbot. The current setup targets Android first, but all code runs on iOS once an EAS build profile is configured.

## Prerequisites

- Node 18+ (Node 22 is already bundled in this repo)
- Expo CLI (`npm install -g expo-cli`) or use `npx expo`
- An Expo project ID (create one at https://expo.dev and copy the `projectId`)
- WordPress site running the Chatbot Handoff plugin from this repository (>= the notifications commit)

## Configuration

Update `app.json` before running the app:

```json
{
  "expo": {
    "extra": {
      "apiBaseUrl": "https://weradmins.com/wp-json/wpch/v1",
      "eas": {
        "projectId": "replace-with-your-eas-project-id"
      }
    }
  }
}
```

- `apiBaseUrl` must point to the site where the plugin is installed (ends with `/wp-json/wpch/v1`).
- `projectId` must match the Expo/EAS project. It is required for `getExpoPushTokenAsync`.

After editing, reload Metro or restart `npx expo start` so the runtime picks up the new config.

## Running the app (Android focus)

```bash
cd mobile-app
npm install
npx expo start --android
```

Use the Expo Go app or an emulator. When the home screen loads the app will:

1. Request push-notification permission
2. Ask Expo for an Expo Push Token
3. Send the token to `POST /wp-json/wpch/v1/devices`

If the device receives a test chat message, a push notification should appear.

## Testing the pipeline

1. Launch the Expo app and confirm the UI shows "Device registered".
2. From the website widget send a new visitor message.
3. Check that a push notification arrives (the payload contains the conversation UUID).

If no notification arrives, inspect `wp-content/debug.log` for `WPCH notifier error` lines and confirm the device token is stored (WordPress option `wpch_device_tokens`).

## Notifications API summary

- `POST /wp-json/wpch/v1/devices` – Register/update a token.
  ```json
  {
    "token": "ExponentPushToken[xxxx]",
    "platform": "android",
    "label": "Pixel 8"
  }
  ```
- `DELETE /wp-json/wpch/v1/devices?token=ExponentPushToken%5Bxxxx%5D` – Remove token.

The plugin sends Expo push messages whenever a visitor sends a new chat message.

## Next steps

- Implement in-app conversation list that opens the WordPress REST endpoints with auth.
- Add secure authentication (JWT or WordPress application passwords) before shipping to production.
- Configure native Android notification channel icons/sounds inside `app.json` if desired.

