import React, { useState, useEffect, useRef } from 'react';
import {
  Modal,
  View,
  Text,
  TouchableOpacity,
  StyleSheet,
  TextInput,
  Animated,
  ActivityIndicator,
  AccessibilityInfo,
  Platform,
} from 'react-native';
import { Mic, X, Search, Volume2 } from 'lucide-react-native';
import { searchByVoice } from '../utils/api';
import { playImpactHaptic, playNotificationHaptic } from '../utils/haptics';

export default function VoiceSearchModal({ visible, onClose, onSearchResults }) {
  const [isListening, setIsListening] = useState(false);
  const [textQuery, setTextQuery] = useState('');
  const [loading, setLoading] = useState(false);
  const [statusMessage, setStatusMessage] = useState('Ketuk mikrofon untuk mulai berbicara');

  // Animasi denyut (pulse) tombol mic
  const pulseAnim = useRef(new Animated.Value(1)).current;
  const pulseInterval = useRef(null);

  useEffect(() => {
    if (isListening) {
      // Jalankan animasi denyut saat mendengarkan
      playImpactHaptic('medium');
      pulseInterval.current = setInterval(() => {
        Animated.sequence([
          Animated.timing(pulseAnim, {
            toValue: 1.3,
            duration: 500,
            useNativeDriver: true,
          }),
          Animated.timing(pulseAnim, {
            toValue: 1.0,
            duration: 500,
            useNativeDriver: true,
          }),
        ]).start();
      }, 1000);

      // Simulasikan perekaman suara setelah 3 detik
      // Di dunia nyata, di sini dipasang listener dari @react-native-voice/voice
      setStatusMessage('Mendengarkan...');
      const timer = setTimeout(() => {
        stopListeningSimulated();
      }, 3500);

      return () => {
        clearInterval(pulseInterval.current);
        clearTimeout(timer);
      };
    } else {
      pulseAnim.setValue(1);
      if (pulseInterval.current) clearInterval(pulseInterval.current);
    }
  }, [isListening]);

  // Mengumumkan status modal ke Screen Reader
  useEffect(() => {
    if (visible) {
      AccessibilityInfo.announceForAccessibility('Modal pencarian suara terbuka. Ketuk mikrofon besar untuk berbicara, atau gunakan kolom teks di bawah.');
    }
  }, [visible]);

  const startListeningSimulated = () => {
    setIsListening(true);
    setTextQuery('');
  };

  const stopListeningSimulated = async () => {
    setIsListening(false);
    playImpactHaptic('heavy');
    setStatusMessage('Memproses suara...');

    // Simulasi kata kunci hasil tangkapan suara
    const simulatedQueries = [
      'cari dokumen inflasi tahun 2026',
      'laporan kemiskinan bps sulawesi utara',
      'gini ratio sulut terbaru',
      'brs keadaan ketenagakerjaan',
    ];
    const randomQuery = simulatedQueries[Math.floor(Math.random() * simulatedQueries.length)];
    
    setTextQuery(randomQuery);
    setStatusMessage(`Didengar: "${randomQuery}"`);
    AccessibilityInfo.announceForAccessibility(`Didengar: ${randomQuery}. Memulai pencarian.`);
    
    // Kirim langsung ke backend API
    await handleVoiceSubmit(randomQuery);
  };

  const handleVoiceSubmit = async (queryToSubmit) => {
    const q = queryToSubmit || textQuery;
    if (!q.trim()) return;

    setLoading(true);
    try {
      const response = await searchByVoice(q);
      if (response.success) {
        playNotificationHaptic('success');
        onSearchResults(response.documents.data, response.parsed);
        onClose();
      } else {
        playNotificationHaptic('warning');
        setStatusMessage('Pencarian tidak membuahkan hasil.');
      }
    } catch (error) {
      playNotificationHaptic('error');
      setStatusMessage('Gagal menghubungi server.');
    } finally {
      setLoading(false);
    }
  };

  return (
    <Modal
      animationType="slide"
      transparent={true}
      visible={visible}
      onRequestClose={onClose}
    >
      <View style={styles.modalOverlay}>
        <View style={styles.modalContent}>
          {/* Header */}
          <View style={styles.header}>
            <Text style={styles.headerTitle} accessibilityRole="header">
              Pencarian Suara
            </Text>
            <TouchableOpacity
              onPress={onClose}
              accessibilityLabel="Tutup pencarian suara"
              accessibilityHint="Menutup modal dialog ini"
              style={styles.closeButton}
            >
              <X size={24} color="#FFF" />
            </TouchableOpacity>
          </View>

          {/* Core Voice Search Area */}
          <View style={styles.voiceArea}>
            <Text style={styles.statusText} accessibilityLiveRegion="assertive">
              {statusMessage}
            </Text>

            <Animated.View style={{ transform: [{ scale: pulseAnim }] }}>
              <TouchableOpacity
                onPress={isListening ? stopListeningSimulated : startListeningSimulated}
                accessibilityLabel={isListening ? "Hentikan mendengarkan suara" : "Mulai merekam suara pencarian"}
                accessibilityHint="Ketuk untuk berbicara tentang dokumen statistik yang Anda cari"
                style={[
                  styles.micButton,
                  isListening && styles.micButtonActive
                ]}
              >
                {isListening ? (
                  <Volume2 size={48} color="#FFF" />
                ) : (
                  <Mic size={48} color="#FFF" />
                )}
              </TouchableOpacity>
            </Animated.View>
          </View>

          {/* Text Fallback Area */}
          <View style={styles.fallbackArea}>
            <Text style={styles.fallbackLabel}>Atau ketik kata kunci:</Text>
            <View style={styles.inputContainer}>
              <TextInput
                style={styles.textInput}
                placeholder="Contoh: Inflasi 2026..."
                placeholderTextColor="#999"
                value={textQuery}
                onChangeText={setTextQuery}
                onSubmitEditing={() => handleVoiceSubmit()}
                accessibilityLabel="Kolom pencarian manual"
              />
              <TouchableOpacity
                onPress={() => handleVoiceSubmit()}
                style={styles.searchButton}
                accessibilityLabel="Cari"
                accessibilityHint="Mencari dokumen sesuai kata kunci di kolom input"
              >
                {loading ? (
                  <ActivityIndicator color="#FFF" size="small" />
                ) : (
                  <Search size={20} color="#FFF" />
                )}
              </TouchableOpacity>
            </View>
          </View>
        </View>
      </View>
    </Modal>
  );
}

const styles = StyleSheet.create({
  modalOverlay: {
    flex: 1,
    backgroundColor: 'rgba(15, 23, 42, 0.85)', // Dark premium overlay
    justifyContent: 'flex-end',
  },
  modalContent: {
    backgroundColor: '#1E293B', // Dark theme modal surface
    borderTopLeftRadius: 28,
    borderTopRightRadius: 28,
    paddingBottom: Platform.OS === 'ios' ? 40 : 24,
    paddingHorizontal: 20,
    maxHeight: '85%',
  },
  header: {
    flexDirection: 'row',
    justifyContent: 'space-between',
    alignItems: 'center',
    paddingVertical: 20,
    borderBottomWidth: 1,
    borderBottomColor: '#334155',
  },
  headerTitle: {
    fontSize: 20,
    fontWeight: 'bold',
    color: '#F8FAFC',
  },
  closeButton: {
    padding: 8,
    borderRadius: 20,
    backgroundColor: '#334155',
  },
  voiceArea: {
    alignItems: 'center',
    paddingVertical: 40,
  },
  statusText: {
    fontSize: 16,
    color: '#CBD5E1',
    marginBottom: 30,
    textAlign: 'center',
    fontWeight: '600',
    minHeight: 24,
  },
  micButton: {
    width: 100,
    height: 100,
    borderRadius: 50,
    backgroundColor: '#3B82F6', // Blue primary
    justifyContent: 'center',
    alignItems: 'center',
    elevation: 8,
    shadowColor: '#3B82F6',
    shadowOffset: { width: 0, height: 4 },
    shadowOpacity: 0.4,
    shadowRadius: 10,
  },
  micButtonActive: {
    backgroundColor: '#EF4444', // Red when active
    shadowColor: '#EF4444',
  },
  fallbackArea: {
    borderTopWidth: 1,
    borderTopColor: '#334155',
    paddingTop: 20,
  },
  fallbackLabel: {
    fontSize: 14,
    color: '#94A3B8',
    marginBottom: 8,
  },
  inputContainer: {
    flexDirection: 'row',
    backgroundColor: '#0F172A',
    borderRadius: 12,
    borderWidth: 1,
    borderColor: '#334155',
    overflow: 'hidden',
  },
  textInput: {
    flex: 1,
    height: 50,
    paddingHorizontal: 16,
    color: '#F8FAFC',
    fontSize: 16,
  },
  searchButton: {
    width: 50,
    backgroundColor: '#3B82F6',
    justifyContent: 'center',
    alignItems: 'center',
  },
});
