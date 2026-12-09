import {
  Chart,
  LineController,
  BarController,
  DoughnutController,
  LineElement,
  BarElement,
  ArcElement,
  PointElement,
  CategoryScale,
  LinearScale,
  Tooltip,
  Legend,
  Filler,
} from "chart.js";

Chart.register(
  LineController,
  BarController,
  DoughnutController,
  LineElement,
  BarElement,
  ArcElement,
  PointElement,
  CategoryScale,
  LinearScale,
  Tooltip,
  Legend,
  Filler
);

/** Halaman Statistik Pengunjung: gambar grafik dari data JSON di #analytics-data. */
export function initAnalytics() {
  const dataEl = document.getElementById("analytics-data");
  if (!dataEl) return;
  const data = JSON.parse(dataEl.textContent);

  const trendCanvas = document.getElementById("trend-chart");
  if (trendCanvas) {
    new Chart(trendCanvas, {
      type: "line",
      data: {
        labels: data.trend.labels,
        datasets: [
          { label: "Kunjungan", data: data.trend.series.hits, borderColor: "#2563eb", backgroundColor: "rgba(37,99,235,.1)", fill: true, tension: 0.3 },
          { label: "Pengunjung unik", data: data.trend.series.unique, borderColor: "#7c3aed", tension: 0.3 },
          { label: "Audio diputar", data: data.trend.series.plays, borderColor: "#16a34a", tension: 0.3 },
          { label: "Diunduh", data: data.trend.series.downloads, borderColor: "#ea580c", tension: 0.3 },
        ],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: "index", intersect: false },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
      },
    });
  }

  const hoursCanvas = document.getElementById("hours-chart");
  if (hoursCanvas) {
    new Chart(hoursCanvas, {
      type: "bar",
      data: {
        labels: Array.from({ length: 24 }, (_, h) => String(h).padStart(2, "0")),
        datasets: [{ label: "Kunjungan", data: data.hours, backgroundColor: "#60a5fa" }],
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { y: { beginAtZero: true, ticks: { precision: 0 } } },
      },
    });
  }

  const deviceCanvas = document.getElementById("device-chart");
  if (deviceCanvas && data.devices.length) {
    new Chart(deviceCanvas, {
      type: "doughnut",
      data: {
        labels: data.devices.map((d) => d.label),
        datasets: [{ data: data.devices.map((d) => d.hits), backgroundColor: ["#2563eb", "#16a34a", "#f59e0b", "#dc2626", "#9ca3af"] }],
      },
      options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: "bottom" } } },
    });
  }
}
