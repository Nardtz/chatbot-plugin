import { useCallback, useEffect, useMemo, useState } from 'react';
import { ActivityIndicator, Platform, Pressable, SafeAreaView, ScrollView, StyleSheet, Text, View } from 'react-native';
import * as Notifications from 'expo-notifications';
import * as Device from 'expo-device';
import Constants from 'expo-constants';

Notifications.setNotificationHandler({
  handleNotification: async () => ({
    shouldShowAlert: true,
    shouldPlaySound: true,
    shouldSetBadge: false,
  }),
});

type RegistrationState = 'idle' | 'registering' | 'registered' | 'unregistering' | 'error';

type GatewayDeviceRecord = {
  token: string;
  platform?: string;
  label?: string;
  created_at?: string;
  last_notified_at?: string | null;
};

const extra = (Constants.expoConfig?.extra ?? {}) as Record<string, unknown>;
const apiBaseUrl = (extra['apiBaseUrl'] as string | undefined) ??
  Constants.manifest2?.extra?.apiBaseUrl ??
  'https://weradmins.com/wp-json/wpch/v1';

const projectId = (Constants.expoConfig?.extra as any)?.eas?.projectId ??
  Constants.easConfig?.projectId ??
  (Constants.manifest2?.extra as any)?.eas?.projectId;

function assertProjectId(): string {
  if (!projectId) {
    throw new Error('Expo project ID missing. Set extra.eas.projectId in app.json.');
  }
  return projectId;
}

async function registerForPushNotificationsAsync(): Promise<string> {
  if (!Device.isDevice) {
    throw new Error('Push notifications require a physical device.');
  }

  const { status: existingStatus } = await Notifications.getPermissionsAsync();
  let finalStatus = existingStatus;

  if (existingStatus !== 'granted') {
    const { status } = await Notifications.requestPermissionsAsync();
    finalStatus = status;
  }

  if (finalStatus !== 'granted') {
    throw new Error('Notification permissions were not granted.');
  }

  const projectIdentifier = assertProjectId();
  const expoToken = await Notifications.getExpoPushTokenAsync({ projectId: projectIdentifier });

  return expoToken.data;
}

async function sendTokenToGateway(token: string, platform: string, label?: string): Promise<GatewayDeviceRecord> {
  const response = await fetch(`${apiBaseUrl}/devices`, {
    method: 'POST',
    headers: {
      'Content-Type': 'application/json',
    },
    body: JSON.stringify({
      token,
      platform,
      label,
    }),
  });

  if (!response.ok) {
    const message = await response.text();
    throw new Error(`Gateway error ${response.status}: ${message}`);
  }

  const json = await response.json();
  return json.device as GatewayDeviceRecord;
}

async function removeTokenFromGateway(token: string): Promise<void> {
  const response = await fetch(`${apiBaseUrl}/devices?token=${encodeURIComponent(token)}`, {
    method: 'DELETE',
  });

  if (!response.ok) {
    const message = await response.text();
    throw new Error(`Gateway error ${response.status}: ${message}`);
  }
}

export default function HomeScreen() {
  const [expoPushToken, setExpoPushToken] = useState<string | null>(null);
  const [registrationState, setRegistrationState] = useState<RegistrationState>('idle');
  const [statusMessage, setStatusMessage] = useState<string>('Waiting to register device…');
  const [errorMessage, setErrorMessage] = useState<string | null>(null);
  const [registeredDevice, setRegisteredDevice] = useState<GatewayDeviceRecord | null>(null);
  const [lastNotification, setLastNotification] = useState<Notifications.Notification | null>(null);

  useEffect(() => {
    if (Platform.OS === 'android') {
      Notifications.setNotificationChannelAsync('default', {
        name: 'Default',
        importance: Notifications.AndroidImportance.MAX,
      }).catch(() => {
        /* noop */
      });
    }
  }, []);

  useEffect(() => {
    const subscription = Notifications.addNotificationReceivedListener((notification) => {
      setLastNotification(notification);
    });

    return () => subscription.remove();
  }, []);

  const label = useMemo(() => {
    const name = Device.deviceName ?? Device.modelName ?? 'Unknown device';
    return `${name}`;
  }, []);

  const registerDevice = useCallback(async () => {
    setRegistrationState('registering');
    setErrorMessage(null);
    setStatusMessage('Requesting push permissions…');

    try {
      const token = await registerForPushNotificationsAsync();
      setStatusMessage('Sending device token to gateway…');
      const record = await sendTokenToGateway(token, Platform.OS, label);
      setExpoPushToken(token);
      setRegisteredDevice(record);
      setStatusMessage('Device registered. You will receive chat notifications.');
      setRegistrationState('registered');
    } catch (error) {
      console.error(error);
      setErrorMessage(error instanceof Error ? error.message : 'Registration failed');
      setRegistrationState('error');
      setStatusMessage('Could not register device.');
    }
  }, [label]);

  const unregisterDevice = useCallback(async () => {
    if (!expoPushToken) {
      return;
    }

    setRegistrationState('unregistering');
    setErrorMessage(null);
    setStatusMessage('Removing device from gateway…');

    try {
      await removeTokenFromGateway(expoPushToken);
      setStatusMessage('Device unregistered.');
      setRegisteredDevice(null);
      setExpoPushToken(null);
      setRegistrationState('idle');
    } catch (error) {
      console.error(error);
      setErrorMessage(error instanceof Error ? error.message : 'Unable to unregister device');
      setRegistrationState('error');
      setStatusMessage('Could not unregister device.');
    }
  }, [expoPushToken]);

  useEffect(() => {
    registerDevice();
  }, [registerDevice]);

  const isBusy = registrationState === 'registering' || registrationState === 'unregistering';

  return (
    <SafeAreaView style={styles.safeArea}>
      <ScrollView contentContainerStyle={styles.container}>
        <View style={styles.card}>
          <Text style={styles.heading}>Agent Notifications</Text>
          <Text style={styles.paragraph}>{statusMessage}</Text>

          {isBusy && <ActivityIndicator style={styles.spacer} />}

          {errorMessage ? (
            <Text style={styles.errorText}>{errorMessage}</Text>
          ) : null}

          <View style={styles.buttonRow}>
            <ActionButton
              title={registrationState === 'registered' ? 'Re-register' : 'Register device'}
              onPress={registerDevice}
              disabled={isBusy}
            />
            <ActionButton
              title="Unregister"
              onPress={unregisterDevice}
              disabled={isBusy || !expoPushToken}
              tone="secondary"
            />
          </View>

          <View style={styles.section}>
            <Text style={styles.sectionHeading}>Device</Text>
            <Text selectable style={styles.monoText}>{label}</Text>
            <Text selectable style={styles.monoText}>{expoPushToken ?? 'No Expo push token yet.'}</Text>
          </View>

          {registeredDevice ? (
            <View style={styles.section}>
              <Text style={styles.sectionHeading}>Gateway Registration</Text>
              <Text selectable style={styles.monoText}>{registeredDevice.token}</Text>
              {registeredDevice.created_at ? (
                <Text style={styles.metaText}>Registered: {registeredDevice.created_at}</Text>
              ) : null}
              {registeredDevice.last_notified_at ? (
                <Text style={styles.metaText}>Last notified: {registeredDevice.last_notified_at}</Text>
              ) : null}
            </View>
          ) : null}

          {lastNotification ? (
            <View style={styles.section}>
              <Text style={styles.sectionHeading}>Most Recent Notification</Text>
              <Text style={styles.monoText}>{lastNotification.request.content.title ?? 'Untitled'}</Text>
              <Text style={styles.metaText}>{lastNotification.request.content.body ?? ''}</Text>
              {lastNotification.request.content.data ? (
                <Text style={styles.metaText}>{JSON.stringify(lastNotification.request.content.data)}</Text>
              ) : null}
            </View>
          ) : null}
        </View>
      </ScrollView>
    </SafeAreaView>
  );
}

type ActionButtonProps = {
  title: string;
  onPress: () => void;
  disabled?: boolean;
  tone?: 'primary' | 'secondary';
};

function ActionButton({ title, onPress, disabled, tone = 'primary' }: ActionButtonProps) {
  const backgroundColor = tone === 'primary' ? '#e60023' : '#f5f5f5';
  const textColor = tone === 'primary' ? '#ffffff' : '#1f2933';

  return (
    <Pressable
      accessibilityRole="button"
      accessibilityState={{ disabled }}
      onPress={onPress}
      disabled={disabled}
      style={({ pressed }) => [
        styles.button,
        { backgroundColor, opacity: pressed ? 0.7 : 1, borderWidth: tone === 'secondary' ? 1 : 0 },
      ]}
    >
      <Text style={[styles.buttonText, { color: textColor }]}>{title}</Text>
    </Pressable>
  );
}

const styles = StyleSheet.create({
  safeArea: {
    flex: 1,
    backgroundColor: '#f8fafc',
  },
  container: {
    padding: 24,
  },
  card: {
    backgroundColor: '#ffffff',
    borderRadius: 16,
    padding: 24,
    shadowColor: '#111827',
    shadowOffset: { width: 0, height: 12 },
    shadowOpacity: 0.08,
    shadowRadius: 24,
    elevation: 6,
  },
  heading: {
    fontSize: 24,
    fontWeight: '600',
    marginBottom: 12,
    color: '#111827',
  },
  paragraph: {
    fontSize: 16,
    lineHeight: 22,
    color: '#4b5563',
  },
  spacer: {
    marginVertical: 16,
  },
  errorText: {
    color: '#b91c1c',
    marginTop: 12,
  },
  buttonRow: {
    flexDirection: 'row',
    gap: 12,
    marginTop: 20,
    flexWrap: 'wrap',
  },
  button: {
    paddingVertical: 12,
    paddingHorizontal: 18,
    borderRadius: 999,
  },
  buttonText: {
    fontSize: 16,
    fontWeight: '600',
    textAlign: 'center',
  },
  section: {
    marginTop: 24,
    borderTopWidth: StyleSheet.hairlineWidth,
    borderTopColor: '#e5e7eb',
    paddingTop: 16,
  },
  sectionHeading: {
    fontSize: 14,
    fontWeight: '600',
    color: '#6b7280',
    marginBottom: 8,
  },
  monoText: {
    fontFamily: Platform.select({ ios: 'Menlo', android: 'monospace', default: 'monospace' }),
    fontSize: 13,
    color: '#1f2933',
    marginBottom: 4,
  },
  metaText: {
    fontSize: 12,
    color: '#6b7280',
  },
});

