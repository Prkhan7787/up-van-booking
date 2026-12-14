(() => {
  const node = document.getElementById('driver-route-map');
  const status = document.getElementById('driver-route-map-status');
  if (!(node instanceof HTMLElement) || !(status instanceof HTMLElement)) return;
  const setStatus = (message) => { status.textContent = message; };
  if (!window.L || typeof L.map !== 'function') {
    setStatus('เปิดแผนที่ไม่ได้ในขณะนี้');
    return;
  }
  let route;
  try { route = JSON.parse(node.dataset.route || '{}'); } catch {
    setStatus('ข้อมูลพิกัดของงานนี้อ่านไม่ได้');
    return;
  }
  const point = (lat, lng) => {
    const y = Number(lat), x = Number(lng);
    return Number.isFinite(y) && Number.isFinite(x) && y >= -90 && y <= 90 && x >= -180 && x <= 180
      ? [y, x] : null;
  };
  const origin = point(route.origin_lat, route.origin_lng);
  const destination = point(route.destination_lat, route.destination_lng);
  if (!origin || !destination) {
    setStatus('พิกัดของงานนี้ไม่ถูกต้อง');
    return;
  }
  const map = L.map(node, {scrollWheelZoom: false});
  L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
    maxZoom: 19, attribution: '&copy; OpenStreetMap contributors'
  }).addTo(map);
  const points = [
    {point: origin, label: 'ต้นทาง'},
    {point: destination, label: 'ปลายทาง'}
  ];
  points.forEach(({point: coords, label}) => {
    const marker = L.marker(coords).addTo(map);
    const popup = document.createElement('span');
    popup.textContent = label;
    marker.bindPopup(popup);
  });
  const bounds = L.latLngBounds([origin, destination]);
  map.fitBounds(bounds, {padding: [24, 24], maxZoom: 13});
  const url = 'https://router.project-osrm.org/route/v1/driving/'
    + origin[1] + ',' + origin[0] + ';' + destination[1] + ',' + destination[0]
    + '?overview=full&geometries=geojson';
  fetch(url, {headers: {Accept: 'application/json'}, cache: 'no-store'})
    .then((response) => {
      if (!response.ok) throw new Error('route');
      return response.json();
    })
    .then((payload) => {
      const coordinates = payload?.routes?.[0]?.geometry?.coordinates;
      if (!Array.isArray(coordinates) || coordinates.length < 2) throw new Error('route');
      const line = L.polyline(coordinates.map(([lng, lat]) => [lat, lng]), {
        color: '#5b2b82', weight: 5, opacity: 0.85
      }).addTo(map);
      map.fitBounds(line.getBounds(), {padding: [24, 24]});
      setStatus('แสดงเส้นทางแนะนำจากตำแหน่งที่บันทึกในคำร้อง');
    })
    .catch(() => setStatus('ระบบเส้นทางไม่ตอบกลับ จึงแสดงหมุดจากพิกัดในคำร้อง'));
})();
