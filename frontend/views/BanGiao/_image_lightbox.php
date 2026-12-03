<!-- Lightbox Modal phóng to ảnh & helper preview nhiều ảnh -->
<div id="imageModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.85);z-index:99999;align-items:center;justify-content:center;" onclick="closeZoom()">
  <span style="position:absolute;top:20px;right:25px;font-size:32px;color:#fff;cursor:pointer;">&times;</span>
  <img id="modalImg" src="" alt="Zoom" style="max-width:90%;max-height:90%;border-radius:10px;box-shadow:0 8px 30px rgba(0,0,0,.5);"/>
</div>

<script>
function zoomImage(src) {
  const modal = document.getElementById('imageModal');
  const img = document.getElementById('modalImg');
  if (!modal || !img) return;
  img.src = src;
  modal.style.display = 'flex';
}

function closeZoom() {
  const modal = document.getElementById('imageModal');
  if (modal) modal.style.display = 'none';
}

function previewMultiple(input, containerId) {
  const box = document.getElementById(containerId);
  if (!box) return;
  box.innerHTML = '';
  if (!input.files || !input.files.length) return;
  Array.from(input.files).forEach(file => {
    if (!file.type.startsWith('image/')) return;
    const reader = new FileReader();
    reader.onload = e => {
      const img = document.createElement('img');
      img.src = e.target.result;
      img.style.cssText = 'width:72px;height:56px;object-fit:cover;border-radius:6px;border:1px solid var(--border);';
      box.appendChild(img);
    };
    reader.readAsDataURL(file);
  });
}

document.addEventListener('keydown', e => {
  if (e.key === 'Escape') closeZoom();
});
</script>
