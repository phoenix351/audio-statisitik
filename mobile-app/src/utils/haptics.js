import * as Haptics from 'expo-haptics';
import { Platform } from 'react-native';

/**
 * Trigger lightweight haptic feedback for item selection or subtle actions.
 */
export async function playSelectionHaptic() {
  try {
    if (Platform.OS !== 'web') {
      await Haptics.selectionAsync();
    }
  } catch (error) {
    console.warn('Gagal memicu haptic selection:', error);
  }
}

/**
 * Trigger impact feedback based on style.
 * @param {string} style - 'light' | 'medium' | 'heavy'
 */
export async function playImpactHaptic(style = 'medium') {
  try {
    if (Platform.OS !== 'web') {
      let impactStyle = Haptics.ImpactFeedbackStyle.Medium;
      if (style === 'light') impactStyle = Haptics.ImpactFeedbackStyle.Light;
      if (style === 'heavy') impactStyle = Haptics.ImpactFeedbackStyle.Heavy;
      
      await Haptics.impactAsync(impactStyle);
    }
  } catch (error) {
    console.warn('Gagal memicu haptic impact:', error);
  }
}

/**
 * Trigger notification feedback.
 * @param {string} type - 'success' | 'warning' | 'error'
 */
export async function playNotificationHaptic(type = 'success') {
  try {
    if (Platform.OS !== 'web') {
      let notificationType = Haptics.NotificationFeedbackType.Success;
      if (type === 'warning') notificationType = Haptics.NotificationFeedbackType.Warning;
      if (type === 'error') notificationType = Haptics.NotificationFeedbackType.Error;

      await Haptics.notificationAsync(notificationType);
    }
  } catch (error) {
    console.warn('Gagal memicu haptic notification:', error);
  }
}
