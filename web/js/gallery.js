import * as THREE from 'three';
import { OrbitControls } from 'three/addons/controls/OrbitControls.js';

let scene, camera, renderer, controls, raycaster, mouse;
let items = [];
let currentLayout = 'grid';
const container = document.getElementById('three-canvas-container');

function initThree() {
    if (!container) return;
    scene = new THREE.Scene();
    scene.background = new THREE.Color(0x0b0e14);
    
    camera = new THREE.PerspectiveCamera(75, container.clientWidth / container.clientHeight, 0.1, 2000);
    camera.position.set(0, 30, 60);

    renderer = new THREE.WebGLRenderer({ antialias: true });
    renderer.setSize(container.clientWidth, container.clientHeight);
    container.appendChild(renderer.domElement);

    controls = new OrbitControls(camera, renderer.domElement);
    controls.enableDamping = true;

    raycaster = new THREE.Raycaster();
    mouse = new THREE.Vector2();

    const ambientLight = new THREE.AmbientLight(0xffffff, 1.0);
    scene.add(ambientLight);

    window.addEventListener('resize', onWindowResize);
    container.addEventListener('mousedown', onMouseDown);
    
    // Handle layout selector change
    const layoutSelector = document.getElementById('layout-selector');
    if (layoutSelector) {
        layoutSelector.addEventListener('change', (e) => {
            currentLayout = e.target.value;
            fetchGalleryData(window.location.href);
        });
    }

    // Handle filter form submission via AJAX
    const filterForm = document.getElementById('filter-form');
    if (filterForm) {
        filterForm.addEventListener('submit', (e) => {
            e.preventDefault();
            const formData = new FormData(filterForm);
            const url = new URL(window.location.href);
            formData.forEach((value, key) => url.searchParams.set(key, value));
            fetchGalleryData(url.toString(), true);
        });
    }

    // Handle pagination clicks via AJAX
    document.addEventListener('click', (e) => {
        const anchor = e.target.closest('.pagination a');
        if (anchor) {
            e.preventDefault();
            fetchGalleryData(anchor.href, true);
        }
    });

    // Handle browser back/forward buttons
    window.addEventListener('popstate', () => {
        fetchGalleryData(window.location.href, false);
    });

    fetchGalleryData(window.location.href, false);
    animate();
}

async function fetchGalleryData(urlStr, shouldPushState = false) {
    const url = new URL(urlStr);
    url.searchParams.set('format', 'json');

    try {
        const response = await fetch(url);
        const data = await response.json();
        
        renderLayout(data.images);
        updateUI(data);

        if (shouldPushState) {
            window.history.pushState(null, '', url.toString());
        }
    } catch (err) {
        console.error("Error fetching gallery data:", err);
    }
}

function updateUI(data) {
    const resultsInfo = document.querySelector('.results-info');
    if (resultsInfo) {
        resultsInfo.textContent = `Total images: ${data.totalCount}`;
    }

    const paginationContainer = document.querySelector('.sidebar .pagination');
    if (paginationContainer && data.pagination_html) {
        paginationContainer.innerHTML = data.pagination_html;
    }
}

function renderLayout(images) {
    items.forEach(item => scene.remove(item));
    items = [];

    if (!images || images.length === 0) return;

    const geometry = new THREE.PlaneGeometry(8, 5);

    if (currentLayout === 'grid') {
        renderGrid(images, geometry);
    } else {
        renderCarousel(images, geometry);
    }
}

function renderGrid(images, geometry) {
    const cols = Math.ceil(Math.sqrt(images.length));
    const spacing = 9;
    for (let i = 0; i < images.length; i++) {
        const row = Math.floor(i / cols);
        const col = i % cols;
        const x = (col - (cols/2 - 0.5)) * spacing;
        const z = (row - (Math.floor(images.length/cols)/2 - 0.5)) * spacing;
        createImagePlane(images[i], geometry, new THREE.Vector3(x, 0, z), 0);
    }
    camera.position.set(0, 40, 60);
    controls.target.set(0, 0, 0);
}

function renderCarousel(images, geometry) {
    const radius = images.length * 4;
    for (let i = 0; i < images.length; i++) {
        const angle = (i / images.length) * Math.PI * 2;
        const x = Math.cos(angle) * radius;
        const z = Math.sin(angle) * radius;
        createImagePlane(images[i], geometry, new THREE.Vector3(x, 0, z), -angle + Math.PI/2);
    }
    camera.position.set(0, 50, 100);
    controls.target.set(0, 0, 0);
}

function createImagePlane(imgData, geometry, position, rotationY) {
    const texture = new THREE.TextureLoader().load(imgData.thumbnail_url);
    const material = new THREE.MeshBasicMaterial({ map: texture, side: THREE.DoubleSide });
    const plane = new THREE.Mesh(geometry, material);
    plane.position.copy(position);
    plane.rotation.y = rotationY;
    plane.userData = imgData;
    scene.add(plane);
    items.push(plane);
    return plane;
}

function onMouseDown(event) {
    const rect = container.getBoundingClientRect();
    mouse.x = ((event.clientX - rect.left) * 2 / container.clientWidth) - 1;
    mouse.y = -((event.clientY - rect.top) * 2 / container.clientHeight) + 1;

    raycaster.setFromCamera(mouse, camera);
    const intersects = raycaster.intersectObjects(items);
    if (intersects.length > 0) {
        window.openModal(intersects[0].object.userData);
    }
}

function onWindowResize() {
    camera.aspect = container.clientWidth / container.clientHeight;
    camera.updateProjectionMatrix();
    renderer.setSize(container.clientWidth, container.clientHeight);
}

function animate() {
    requestAnimationFrame(animate);
    controls.update();
    renderer.render(scene, camera);
}

window.openModal = function(img) {
    document.getElementById('modal-img').src = img.full_url;
    document.getElementById('modal-file').textContent = img.file_name || '';
    document.getElementById('modal-dim').textContent = img.width + '×' + img.height;
    document.getElementById('modal-model').textContent = img.model || 'unknown';
    document.getElementById('modal-params').textContent = (img.seed ? 'Seed: ' + img.seed + '  ' : '') + (img.steps ? 'Steps: ' + img.steps + '  ' : '');
    document.getElementById('modal-prompt').textContent = img.prompt || '(none)';
    document.getElementById('modal-negprompt').textContent = img.negative_prompt || '(none)';
    const tagContainer = document.getElementById('modal-tags');
    tagContainer.innerHTML = '';
    if (img.tags) {
        img.tags.forEach(t => {
            const a = document.createElement('a');
            a.className = 'tag-cloud-item';
            a.textContent = t;
            tagContainer.appendChild(a);
        });
    }
    document.getElementById('modal').classList.add('active');
};

window.closeModal = function() {
    document.getElementById('modal').classList.remove('active');
};


initThree();
