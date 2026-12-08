import React from 'react';
import { render, waitFor } from '@testing-library/react-native';
import DashboardScreen from '../screens/DashboardScreen';
import DetailScreen from '../screens/DetailScreen';

// Mock dependensi expo-audio
jest.mock('expo-audio', () => {
  const mockPlay = jest.fn();
  const mockPause = jest.fn();
  const mockSeekTo = jest.fn();
  const mockRelease = jest.fn();
  const mockAddListener = jest.fn().mockReturnValue({ remove: jest.fn() });

  return {
    createAudioPlayer: jest.fn().mockImplementation(() => ({
      play: mockPlay,
      pause: mockPause,
      seekTo: mockSeekTo,
      release: mockRelease,
      addListener: mockAddListener,
      playbackRate: 1.0,
    })),
    setAudioModeAsync: jest.fn().mockResolvedValue({}),
  };
});

// Mock dependensi expo-haptics
jest.mock('expo-haptics', () => ({
  selectionAsync: jest.fn().mockResolvedValue({}),
  impactAsync: jest.fn().mockResolvedValue({}),
  notificationAsync: jest.fn().mockResolvedValue({}),
  ImpactFeedbackStyle: { Light: 0, Medium: 1, Heavy: 2 },
  NotificationFeedbackType: { Success: 0, Warning: 1, Error: 2 },
}));

// Mock dependensi expo-file-system
jest.mock('expo-file-system', () => ({
  documentDirectory: 'file:///mock/doc/',
  cacheDirectory: 'file:///mock/cache/',
  getInfoAsync: jest.fn().mockResolvedValue({ exists: true }),
  createDownloadResumable: jest.fn().mockReturnValue({
    downloadAsync: jest.fn().mockResolvedValue({ status: 200, uri: 'file:///mock/doc/audio_123.mp3' }),
  }),
  deleteAsync: jest.fn().mockResolvedValue({}),
  writeAsStringAsync: jest.fn().mockResolvedValue({}),
  EncodingType: { Base64: 'base64' },
}));

// Mock AsyncStorage
jest.mock('@react-native-async-storage/async-storage', () => ({
  getItem: jest.fn().mockResolvedValue(null),
  setItem: jest.fn().mockResolvedValue(null),
}));

// Mock utilitas API
jest.mock('../utils/api', () => ({
  fetchIndicators: jest.fn().mockResolvedValue([
    { id: 1, name: 'Inflasi', slug: 'inflasi', active_documents_count: 5 },
  ]),
  fetchDocuments: jest.fn().mockResolvedValue({
    data: [
      {
        uuid: '123',
        title: 'Laporan Inflasi Juni 2026',
        type: 'publication',
        year: 2026,
        audio_duration_formatted: '02:00',
        play_count: 3,
        mp3_url: 'http://mock.com/audio.mp3',
      },
    ],
  }),
  fetchDocumentDetail: jest.fn().mockResolvedValue({
    uuid: '123',
    title: 'Laporan Inflasi Juni 2026',
    type: 'publication',
    year: 2026,
    description: 'Deskripsi lengkap',
    file_name: 'inflasi.pdf',
    file_url: 'http://mock.com/doc.pdf',
    mp3_url: 'http://mock.com/audio.mp3',
    audio_duration: 120,
    audio_duration_formatted: '02:00',
    play_count: 3,
    download_count: 2,
    indicator: { id: 1, name: 'Inflasi', slug: 'inflasi' },
  }),
  incrementPlayCount: jest.fn().mockResolvedValue({}),
  incrementDownloadCount: jest.fn().mockResolvedValue({}),
}));

const mockNavigation = {
  navigate: jest.fn(),
  goBack: jest.fn(),
};

const mockRoute = {
  params: { uuid: '123' },
};

describe('DashboardScreen Accessibility Tests', () => {
  it('should render the Floating Action Button for Voice Search with correct accessibility props', async () => {
    const { getByLabelText } = await render(<DashboardScreen navigation={mockNavigation} />);
    const fab = getByLabelText('Mulai pencarian suara');
    
    expect(fab.props.accessibilityRole).toBe('button');
    expect(fab.props.accessibilityHint).toBe('Ketuk untuk membuka modal pencarian suara berbasis teks dan audio');
  });

  it('should render indicator buttons with correct accessibility role', async () => {
    const { getByLabelText } = await render(<DashboardScreen navigation={mockNavigation} />);
    
    // Tunggu hingga saringan indikator selesai dimuat dari API mock
    await waitFor(() => {
      expect(getByLabelText('Kategori Inflasi. Berisi 5 dokumen. ')).toBeTruthy();
    });
    
    const indicator = getByLabelText('Kategori Inflasi. Berisi 5 dokumen. ');
    expect(indicator.props.accessibilityRole).toBe('checkbox');
  });
});

describe('DetailScreen Accessibility Tests', () => {
  it('should render the back button with proper accessibility label', async () => {
    const { getByLabelText } = await render(<DetailScreen route={mockRoute} navigation={mockNavigation} />);
    
    // Tunggu hingga screen selesai memuat data dan loading spinner hilang
    await waitFor(() => {
      expect(getByLabelText('Kembali ke dashboard')).toBeTruthy();
    });
    
    const backBtn = getByLabelText('Kembali ke dashboard');
    expect(backBtn.props.accessibilityHint).toBe('Mengarahkan kembali ke daftar dokumen utama');
  });

  it('should render the audio progress seek bar with adjustable role and actions', async () => {
    const { getByLabelText } = await render(<DetailScreen route={mockRoute} navigation={mockNavigation} />);
    
    // Tunggu hingga screen selesai memuat data
    await waitFor(() => {
      expect(getByLabelText('Posisi putar audio')).toBeTruthy();
    });
    
    const seekBar = getByLabelText('Posisi putar audio');
    expect(seekBar.props.accessibilityRole).toBe('adjustable');
    expect(seekBar.props.accessibilityActions).toEqual([
      { name: 'increment', label: 'Maju 10 detik' },
      { name: 'decrement', label: 'Mundur 10 detik' },
    ]);
  });
});
