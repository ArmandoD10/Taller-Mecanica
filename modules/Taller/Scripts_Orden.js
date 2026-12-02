document.addEventListener('DOMContentLoaded', () => {
    actualizarTablaInspecciones();
    cargarMonitorTaller(); 
    cargarCatalogoServicios();

    // Cierra los buscadores dinámicos al dar clic afuera
    document.addEventListener('click', (e) => {
        if (!e.target.closest('#busqueda_repuesto') && !e.target.closest('#res_repuestos')) {
            const r = document.getElementById('res_repuestos');
            if(r) r.classList.add('d-none');
        }
        if (!e.target.closest('#busqueda_servicio') && !e.target.closest('#res_servicios')) {
            const s = document.getElementById('res_servicios');
            if(s) s.classList.add('d-none');
        }
    });
});

// Variables globales para el "Carrito" de la Orden
let serviciosAgregados = [];
let repuestosAgregados = [];
let idInspeccionSeleccionada = 0;
let inventarioInspecciones = [];
let catalogoServicios = [];

/**
 * 1. CARGA DE INSPECCIONES PENDIENTES
 */

function agregarServicioA_Orden(id, nombre, precio) {
    serviciosAgregados.push({ id_tipo: id, nombre: nombre, cant: 1, precio: parseFloat(precio) });
    renderizarListasOrden();
}

function actualizarTablaInspecciones() {
    const busqueda = document.getElementById('filtro_inspeccion').value.toLowerCase();
    const tbody = document.getElementById('tbody_inspecciones');
    const cnt = document.getElementById('cnt_pendientes');
    
    if(!tbody) return;

    fetch('/Taller/Taller-Mecanica/modules/Taller/Archivo_Orden.php?action=listar_inspecciones')
    .then(res => res.text())
    .then(text => {
        try {
            const res = JSON.parse(text);
            
            if (!res.success) {
                console.error("Error en el servidor:", res.message);
                return;
            }

            inventarioInspecciones = res.data;
            const filtrados = res.data.filter(i => 
                (i.placa || '').toLowerCase().includes(busqueda) || 
                (i.cliente_nombre || '').toLowerCase().includes(busqueda) ||
                (i.id_inspeccion || '').toString().includes(busqueda)
            );

            const disponiblesCount = filtrados.filter(i => !(parseInt(i.id_orden_activa || 0, 10) > 0)).length;
            if(cnt) cnt.textContent = `${disponiblesCount} Inspecciones`;

            tbody.innerHTML = '';

            if (filtrados.length === 0) {
                tbody.innerHTML = '<tr><td colspan="7" class="text-center py-4 text-muted small">No hay inspecciones pendientes en esta sucursal.</td></tr>';
                return;
            }

            filtrados.forEach(ins => {
                const marca = ins.marca || 'S/M';
                const modelo = ins.modelo || 'S/M';
                const placa = ins.placa || 'SIN PLACA';
                const cliente = ins.cliente_nombre || 'Cliente no reg.';
                const criticos = parseInt(ins.hallazgos_criticos || 0);
                const idOrdActiva = parseInt(ins.id_orden_activa || 0, 10);
                
                const badgeColor = criticos > 0 ? 'bg-danger' : 'bg-warning text-dark';
                const badgeOrdenActiva = idOrdActiva > 0
                    ? `<span class="badge bg-warning text-dark border border-warning ms-1" style="font-size:0.7rem"><i class="fas fa-lock me-1"></i>Orden activa ORD-${idOrdActiva}</span>`
                    : '';

                const colAccion = idOrdActiva > 0
                    ? `<span class="badge bg-warning text-dark border border-warning d-inline-block mb-1"><i class="fas fa-exclamation-circle me-1"></i>Orden activa ORD-${idOrdActiva}</span><br>
                       <button class="btn btn-secondary btn-sm fw-bold px-3" disabled title="El vehículo [${placa}] ya tiene la orden activa ORD-${idOrdActiva} en proceso.">
                           <i class="fas fa-ban me-1"></i> Crear Orden
                       </button>`
                    : `<button class="btn btn-success btn-sm fw-bold px-3 shadow-sm" 
                               onclick="prepararNuevaOrden(${ins.id_inspeccion})">
                           <i class="fas fa-file-signature me-1"></i> Crear Orden
                       </button>`;

                tbody.innerHTML += `
                    <tr class="${idOrdActiva > 0 ? 'table-light text-muted' : ''}">
                        <td class="ps-4 fw-bold text-primary">#${ins.id_inspeccion}</td>
                        <td>
                            <div class="fw-bold text-dark">${marca} ${modelo}</div>
                            <small class="badge bg-dark" style="font-size:0.7rem">${placa}</small>${badgeOrdenActiva}
                        </td>
                        <td>${cliente}</td>
                        <td><span class="badge bg-light text-dark border small">General</span></td>
                        <td class="text-center">
                            <span class="badge ${badgeColor}">${criticos} Críticos</span>
                        </td>
                        <td class="small text-muted">${ins.fecha_inspeccion}</td>
                        <td class="text-center">${colAccion}</td>
                    </tr>`;
            });

        } catch (e) {
            console.error("Error al procesar JSON. El servidor respondió:", text);
        }
    })
    .catch(err => console.error("Error en la petición:", err));
}

/**
 * 2. PREPARACIÓN DEL MODAL DE ORDEN
 */
function prepararNuevaOrden(idInspeccion) {
    const insLocal = inventarioInspecciones.find(i => parseInt(i.id_inspeccion, 10) === parseInt(idInspeccion, 10));
    if (insLocal && parseInt(insLocal.id_orden_activa || 0, 10) > 0) {
        const placaLocal = insLocal.placa || `#${insLocal.id_vehiculo || ''}`;
        Swal.fire('Orden Activa', `El vehículo [${placaLocal}] ya tiene la orden activa ORD-${insLocal.id_orden_activa} en proceso.`, 'warning');
        return;
    }

    idInspeccionSeleccionada = idInspeccion;

    fetch(`../../modules/Taller/Archivo_Orden.php?action=obtener_detalle_inspeccion&id=${idInspeccion}`)
    .then(res => res.json())
    .then(res => {
        if (res.info_vehiculo && parseInt(res.info_vehiculo.id_orden_activa || 0, 10) > 0) {
            const placaSrv = res.info_vehiculo.placa || 'S/P';
            Swal.fire('Orden Activa', `El vehículo [${placaSrv}] ya tiene la orden activa ORD-${res.info_vehiculo.id_orden_activa} en proceso.`, 'warning');
            actualizarTablaInspecciones();
            return;
        }
        if (res.info_vehiculo) {
            document.getElementById('modal_cliente_nombre').textContent = res.info_vehiculo.cliente_nombre;
            document.getElementById('modal_vehiculo_placa').textContent = res.info_vehiculo.placa || 'N/A';
            document.getElementById('modal_vehiculo_modelo').textContent = `${res.info_vehiculo.marca} ${res.info_vehiculo.modelo}`;
            document.getElementById('modal_vehiculo_color').textContent = res.info_vehiculo.color_nombre;
        }

        const listaH = document.getElementById('lista_hallazgos_sugeridos');
        const listaT = document.getElementById('lista_trabajos_solicitados');
        
        listaH.innerHTML = '';
        listaT.innerHTML = ''; 
        
        if(res.hallazgos && res.hallazgos.length > 0) {
            res.hallazgos.forEach(h => {
                const icono = h.estado === 'D' ? 'fa-times-circle text-danger' : 'fa-exclamation-triangle text-warning';
                listaH.innerHTML += `
                    <li class="list-group-item d-flex justify-content-between align-items-center small">
                        <span><i class="fas ${icono} me-2"></i>${h.elemento}</span>
                        <span class="badge bg-light text-dark border">${h.categoria}</span>
                    </li>`;
            });
        } else {
            listaH.innerHTML = '<li class="list-group-item small text-muted text-center py-3">Vehículo sin novedades críticas</li>';
        }

        if(res.trabajos && res.trabajos.length > 0) {
            res.trabajos.forEach(t => {
                listaT.innerHTML += `<li class="list-group-item small fw-bold text-dark"><i class="fas fa-check-circle text-primary me-2"></i> ${t.descripcion}</li>`;
            });
        } else {
            listaT.innerHTML = '<li class="list-group-item small text-muted text-center py-2">No se especificaron trabajos en recepción</li>';
        }

        new bootstrap.Modal(document.getElementById('modalCrearOrden')).show();
    });
}

/**
 * 3. LÓGICA DEL "CARRITO" DE LA ORDEN
 */

function cargarCatalogoServicios() {
    fetch('../../modules/Taller/Archivo_Orden.php?action=listar_catalogo_servicios')
    .then(res => res.json())
    .then(res => {
        if (res.success) catalogoServicios = res.data;
    });
}

document.getElementById('busqueda_servicio').addEventListener('input', function() {
    const term = this.value.toLowerCase().trim();
    const lista = document.getElementById('res_servicios');
    
    if(term.length < 2) { lista.classList.add('d-none'); return; }

    const filtrados = catalogoServicios.filter(s => s.nombre.toLowerCase().includes(term));
    
    lista.innerHTML = '';
    if(filtrados.length > 0) {
        lista.classList.remove('d-none');
        filtrados.forEach(s => {
            const li = document.createElement('li');
            li.className = 'list-group-item list-group-item-action d-flex justify-content-between align-items-center cursor-pointer py-2';
            li.innerHTML = `
                <span class="small fw-bold text-dark"><i class="fas fa-wrench text-primary me-2"></i>${s.nombre}</span>
                <span class="badge bg-success shadow-sm">$${parseFloat(s.precio_valor).toFixed(2)}</span>
            `;
            li.onclick = () => {
                agregarServicioA_Orden(s.id_tipo_servicio, s.nombre, s.precio_valor);
                lista.classList.add('d-none');
                document.getElementById('busqueda_servicio').value = '';
            };
            lista.appendChild(li);
        });
    } else {
        lista.innerHTML = '<li class="list-group-item text-muted small py-2">No se encontraron servicios.</li>';
        lista.classList.remove('d-none');
    }
});

function agregarRepuestoA_Orden(art) {
    const stockDisponible = parseInt(art.stock_sucursal);

    if (stockDisponible <= 0) {
        alert(`❌ No hay stock de "${art.nombre}" en esta sucursal. Debe solicitar una transferencia.`);
        return;
    }

    const existe = repuestosAgregados.find(r => r.id_art === art.id_articulo);
    if(existe && (existe.cant + 1) > stockDisponible) {
        alert("⚠️ Cantidad máxima alcanzada según stock disponible.");
        return;
    }

    repuestosAgregados.push({ 
        id_art: art.id_articulo, 
        nombre: art.nombre, 
        cant: 1, 
        precio: art.precio,
        stock_limite: stockDisponible 
    });
    renderizarListasOrden();
}

function eliminarItem(tipo, index) {
    if(tipo === 'servicio') serviciosAgregados.splice(index, 1);
    else repuestosAgregados.splice(index, 1);
    renderizarListasOrden();
}

function renderizarListasOrden() {
    const listaServ = document.getElementById('lista_servicios_orden');
    const listaRep = document.getElementById('lista_repuestos_orden');
    let total = 0;

    listaServ.innerHTML = '';
    listaRep.innerHTML = '';

    serviciosAgregados.forEach((s, i) => {
        const precio = parseFloat(s.precio) || 0;
        const cant = parseInt(s.cant) || 1;
        const sub = cant * precio;
        total += sub;

        listaServ.innerHTML += `
            <tr>
                <td class="small">${s.nombre}</td>
                <td class="text-center">
                    <input type="number" class="form-control form-control-sm text-center border-primary" 
                           style="width:60px; margin:auto;" value="${cant}" 
                           onchange="actualizarCant('serv', ${i}, this.value)">
                </td>
                <td class="text-end">$${precio.toFixed(2)}</td>
                <td class="text-end fw-bold text-dark">$${sub.toFixed(2)}</td>
                <td class="text-center"><button class="btn btn-link text-danger p-0" onclick="eliminarItem('servicio', ${i})"><i class="fas fa-times"></i></button></td>
            </tr>`;
    });

    repuestosAgregados.forEach((r, i) => {
        const precio = parseFloat(r.precio) || 0;
        const cant = parseInt(r.cant) || 1;
        const sub = cant * precio;
        total += sub;

        listaRep.innerHTML += `
            <tr>
                <td class="small">${r.nombre}</td>
                <td class="text-center">
                    <input type="number" class="form-control form-control-sm text-center border-warning" 
                           style="width:60px; margin:auto;" value="${cant}" 
                           onchange="actualizarCant('rep', ${i}, this.value)">
                </td>
                <td class="text-end">$${precio.toFixed(2)}</td>
                <td class="text-end fw-bold text-dark">$${sub.toFixed(2)}</td>
                <td class="text-center"><button class="btn btn-link text-danger p-0" onclick="eliminarItem('repuesto', ${i})"><i class="fas fa-times"></i></button></td>
            </tr>`;
    });

    document.getElementById('txt_total_orden').textContent = `$${total.toFixed(2)}`;
    window.montoTotalCalculado = total;
}

function actualizarCant(tipo, index, nuevaCant) {
    const cantidad = parseInt(nuevaCant);

    if (isNaN(cantidad) || cantidad <= 0) {
        alert("La cantidad debe ser al menos 1");
        renderizarListasOrden();
        return;
    }

    if (tipo === 'rep') {
        const item = repuestosAgregados[index];
        if (cantidad > item.stock_limite) {
            alert(`⚠️ Solo hay ${item.stock_limite} unidades en stock.`);
            renderizarListasOrden();
            return;
        }
        repuestosAgregados[index].cant = cantidad;
    } else {
        serviciosAgregados[index].cant = cantidad;
    }

    renderizarListasOrden();
}

/**
 * 4. GUARDADO FINAL
 */
/**
 * Realiza el guardado de la Orden Maestra (Servicios + Repuestos)
 * integrando SweetAlert2 para confirmaciones y estados de carga.
 */
function guardarOrdenServicio() {
    // 1. Validación inicial del "Carrito"
    if(serviciosAgregados.length === 0) {
        Swal.fire({
            title: 'Orden Incompleta',
            text: "⚠️ Debe agregar al menos un servicio (mano de obra) a la orden.",
            icon: 'warning',
            target: document.getElementById('modalCrearOrden') // Se muestra sobre el modal
        });
        return;
    }

    // 2. Mensaje de confirmación antes de procesar
    Swal.fire({
        title: '¿Crear Orden de Servicio?',
        text: "Se generará la orden de trabajo y se reservarán los repuestos en el inventario.",
        icon: 'question',
        showCancelButton: true,
        confirmButtonColor: '#28a745',
        cancelButtonColor: '#d33',
        confirmButtonText: 'Sí, crear orden',
        cancelButtonText: 'Cancelar',
        target: document.getElementById('modalCrearOrden')
    }).then((result) => {
        if (result.isConfirmed) {
            // 3. Estado de carga mientras se procesa en el servidor
            Swal.fire({
                title: 'Procesando...',
                text: 'Generando registro maestro de taller',
                allowOutsideClick: false,
                target: document.getElementById('modalCrearOrden'),
                didOpen: () => { Swal.showLoading(); }
            });

            const payload = {
                id_inspeccion: idInspeccionSeleccionada,
                descripcion: document.getElementById('obs_orden').value,
                monto_total: window.montoTotalCalculado,
                servicios: serviciosAgregados,
                repuestos: repuestosAgregados
            };

            fetch('../../modules/Taller/Archivo_Orden.php?action=guardar_orden_maestra', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify(payload)
            })
            .then(res => res.json())
            .then(res => {
                Swal.close(); // Cerramos el loading

                if(res.success) {
                    // 4. Cerramos el modal de Bootstrap primero
                    const modalEl = document.getElementById('modalCrearOrden');
                    const modalBS = bootstrap.Modal.getInstance(modalEl);
                    if (modalBS) modalBS.hide();

                    // 5. Mensaje de éxito final en la pantalla principal
                    Swal.fire({
                        title: '¡Orden Creada!',
                        text: `La Orden de Servicio #ORD-${res.id_orden} ha sido registrada con éxito.`,
                        icon: 'success',
                        confirmButtonColor: '#1a73e8'
                    }).then(() => {
                        location.reload(); // Recargamos para actualizar el monitor del taller
                    });
                } else {
                    Swal.fire({
                        title: 'Error de Guardado',
                        text: res.message,
                        icon: 'error',
                        target: document.getElementById('modalCrearOrden')
                    });
                }
            })
            .catch(err => {
                Swal.close();
                console.error("Error en la petición:", err);
                Swal.fire({
                    title: 'Error de Conexión',
                    text: 'No se pudo comunicar con el servidor de taller.',
                    icon: 'error',
                    target: document.getElementById('modalCrearOrden')
                });
            });
        }
    });
}

function seleccionarRepuestoBuscador(art) {
    const id = art.id_articulo;
    const nombre = art.nombre;
    const precio = parseFloat(art.precio_venta) || 0;
    const stock = parseInt(art.stock_sucursal) || 0;

    if (stock <= 0) {
        alert(`❌ No hay stock de "${nombre}"`);
        return;
    }

    repuestosAgregados.push({
        id_art: id,
        nombre: nombre,
        cant: 1,
        precio: precio,
        stock_limite: stock
    });

    document.getElementById('busqueda_repuesto').value = '';
    document.getElementById('res_repuestos').classList.add('d-none');
    
    renderizarListasOrden();
}

document.getElementById('busqueda_repuesto').addEventListener('input', function() {
    const term = this.value.trim();
    const lista = document.getElementById('res_repuestos');
    
    if(term.length < 2) { lista.classList.add('d-none'); return; }

    fetch(`../../modules/Taller/Archivo_Orden.php?action=buscar_repuestos_stock&term=${term}`)
    .then(res => res.json())
    .then(response => {
        lista.innerHTML = '';
        if(response.success && response.data.length > 0) {
            lista.classList.remove('d-none');
            response.data.forEach(art => {
                const img = art.imagen ? art.imagen : '../../img/default_part.png';
                const li = document.createElement('li');
                li.className = 'list-group-item list-group-item-action d-flex align-items-center cursor-pointer';
                li.innerHTML = `
                    <img src="${img}" class="rounded me-2" style="width:40px; height:40px; object-fit:cover;">
                    <div class="flex-grow-1">
                        <div class="fw-bold small">${art.nombre}</div>
                        <small class="text-muted">Stock: ${art.stock_sucursal} | </small>
                        <small class="text-primary fw-bold">$${parseFloat(art.precio_venta).toFixed(2)}</small>
                    </div>
                `;
                li.onclick = () => {
                    seleccionarRepuestoBuscador(art);
                    lista.classList.add('d-none');
                    document.getElementById('busqueda_repuesto').value = '';
                };
                lista.appendChild(li);
            });
        }
    });
});

function cargarMonitorTaller() {
    fetch('../../modules/Taller/Archivo_Orden.php?action=listar_monitor_taller')
    .then(res => res.json())
    .then(res => {
        const tbody = document.getElementById('tbody_ordenes_activas');
        if(!tbody || !res.success) return;

        tbody.innerHTML = '';
        
        if(res.data.length === 0) {
            tbody.innerHTML = '<tr><td colspan="6" class="text-center py-4 text-muted small">No hay vehículos trabajando actualmente.</td></tr>';
            return;
        }

        res.data.forEach(o => {
            const total = parseInt(o.total_servicios) || 0;
            const listos = parseInt(o.servicios_listos) || 0;
            const porcentaje = total > 0 ? Math.round((listos / total) * 100) : 0;
            
            let colorBarra = 'bg-info';
            if(porcentaje > 50) colorBarra = 'bg-primary';
            if(porcentaje === 100) colorBarra = 'bg-success';

            let badgeEstado = `<span class="badge bg-light text-dark border small"><i class="fas fa-clock me-1"></i> ${o.nombre_proceso}</span>`;
            if(o.nombre_proceso === 'Reparación' || o.nombre_proceso === 'En Reparación') {
                badgeEstado = `<span class="badge bg-warning text-dark border-warning small"><i class="fas fa-wrench me-1"></i> ${o.nombre_proceso}</span>`;
            }

            tbody.innerHTML += `
                <tr>
                    <td class="ps-4 fw-bold text-success">ORD-${o.id_orden}</td>
                    <td>
                        <div class="fw-bold text-dark">${o.marca} ${o.modelo}</div>
                        <small class="text-muted">${o.cliente_nombre} | <b>${o.placa}</b></small>
                    </td>
                    <td>
                        <div class="small fw-bold text-secondary">
                            <i class="fas fa-user-cog me-1"></i> ${o.tecnico_principal || 'Pendiente Asignar'}
                        </div>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-2">
                            <div class="progress" style="height: 8px; width: 80px; flex-shrink: 0;">
                                <div class="progress-bar ${colorBarra} progress-bar-striped progress-bar-animated" style="width: ${porcentaje}%"></div>
                            </div>
                            <small class="fw-bold" style="font-size: 0.7rem;">${porcentaje}%</small>
                        </div>
                        <div class="mt-1">${badgeEstado}</div>
                    </td>
                    <td>
                        <span class="badge bg-soft-primary text-primary" title="Servicios">
                            <i class="fas fa-concierge-bell me-1"></i> ${listos}/${total}
                        </span>
                        <span class="badge bg-soft-warning text-warning" title="Repuestos">
                            <i class="fas fa-box-open me-1"></i> ${o.total_repuestos}
                        </span>
                    </td>
                    <td class="text-end pe-4">
                        <button class="btn btn-outline-dark btn-sm shadow-sm" onclick="verDetalleOrden(${o.id_orden})">
                            <i class="fas fa-eye"></i>
                        </button>
                    </td>
                </tr>`;
        });
    });
}

function verDetalleOrden(idOrden) {
    document.getElementById('det_id_orden').textContent = `#${idOrden}`;
    
    fetch(`../../modules/Taller/Archivo_Orden.php?action=obtener_detalle_orden_completo&id=${idOrden}`)
    .then(res => res.json())
    .then(res => {
        if (!res.success) return;

        const contServ = document.getElementById('det_lista_servicios');
        contServ.innerHTML = '';
        res.servicios.forEach(s => {
            const pUnit = parseFloat(s.precio) || 0; 
            const cant = parseInt(s.cantidad) || 0;
            const subtotal = pUnit * cant;

            contServ.innerHTML += `
                <div class="list-group-item d-flex justify-content-between align-items-center p-2">
                    <div class="small fw-bold">${s.nombre}</div>
                    <div class="text-end">
                        <div class="small text-muted">${cant} x $${pUnit.toFixed(2)}</div>
                        <div class="fw-bold text-dark">$${subtotal.toFixed(2)}</div>
                    </div>
                </div>`;
        });

        const contRep = document.getElementById('det_lista_repuestos');
        contRep.innerHTML = '';
        res.repuestos.forEach(r => {
            const pUnit = parseFloat(r.precio) || 0;
            const cant = parseInt(r.cantidad) || 0;
            const subtotal = pUnit * cant;
            const img = r.imagen ? r.imagen : '../../img/default_part.png';

            contRep.innerHTML += `
                <div class="list-group-item d-flex align-items-center p-2">
                    <img src="${img}" class="rounded me-2" style="width:40px; height:40px; object-fit:cover;">
                    <div class="flex-grow-1 small fw-bold">${r.nombre}</div>
                    <div class="text-end">
                        <div class="small text-muted">${cant} x $${pUnit.toFixed(2)}</div>
                        <div class="fw-bold text-dark">$${subtotal.toFixed(2)}</div>
                    </div>
                </div>`;
        });

        const totalFinal = parseFloat(res.total) || 0;
        document.getElementById('det_total_orden').textContent = `$${totalFinal.toLocaleString('en-US', {minimumFractionDigits: 2})}`;
        
        new bootstrap.Modal(document.getElementById('modalVerDetalleOrden')).show();
    });
}

