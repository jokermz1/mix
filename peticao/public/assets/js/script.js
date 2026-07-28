// script.js - Atualizado para Nexus Editor

document.addEventListener('DOMContentLoaded', () => {
  const conteudo = document.getElementById('conteudo');
  const titulo = document.getElementById('titulo');
  const corTitulo = document.getElementById('cor-titulo');
  const tamanhoTitulo = document.getElementById('tamanho-titulo');
  const botoesInserir = document.querySelectorAll('.insert-btn');
  const btnVisualizar = document.getElementById('btn-visualizar');
  const barraFormatar = document.getElementById('barra-formatar');
  const modalExcluir = document.getElementById('modal-excluir');
  const btnCancelarExcluir = document.getElementById('btn-cancelar-excluir');
  const btnConfirmarExcluir = document.getElementById('btn-confirmar-excluir');

  let isDragActive = false;
  let dragOverElement = null;
  let textoAtivo = null;
  let itemParaExcluir = null;

  // Carregar dados salvos
  carregarDoLocalStorage();

  // Eventos do título
  corTitulo.addEventListener('input', () => {
    titulo.style.color = corTitulo.value;
    salvarNoLocalStorage();
  });

  tamanhoTitulo.addEventListener('change', () => {
    const valor = Math.max(16, Math.min(72, parseInt(tamanhoTitulo.value) || 36));
    tamanhoTitulo.value = valor;
    titulo.style.fontSize = valor + 'px';
    salvarNoLocalStorage();
  });

  titulo.addEventListener('input', salvarNoLocalStorage);

  // Botões de inserção
  botoesInserir.forEach(btn => {
    btn.addEventListener('click', (e) => {
      const tipo = e.currentTarget.dataset.type;
      if (tipo === 'divisor') {
        adicionarDivisor();
      } else {
        adicionarItem(tipo);
      }
      atualizarNumerosSequenciais();
    });
  });

  // Configurar barra de formatação
  document.querySelectorAll('.btn-formato').forEach(btn => {
    btn.addEventListener('click', (e) => {
      if (!textoAtivo) return;
      const acao = btn.dataset.acao;
      aplicarFormatacao(acao);
      salvarNoLocalStorage();
    });
  });

  // Fechar barra de formatação ao clicar fora
  document.addEventListener('click', (e) => {
    if (!e.target.closest('.item-texto') && !e.target.closest('.barra-formatar')) {
      barraFormatar.style.display = 'none';
      textoAtivo = null;
    }
  });

  // Modal de exclusão
  btnCancelarExcluir?.addEventListener('click', () => {
    modalExcluir.style.display = 'none';
    itemParaExcluir = null;
  });

  btnConfirmarExcluir?.addEventListener('click', () => {
    if (itemParaExcluir) {
      itemParaExcluir.remove();
      salvarNoLocalStorage();
      atualizarNumerosSequenciais();
      itemParaExcluir = null;
    }
    modalExcluir.style.display = 'none';
  });

  // Drag & Drop
  setupDragAndDrop();

  function setItemAlign(item, align) {
    item.classList.remove('align-left', 'align-center', 'align-right');
    item.classList.add('align-' + align);
    item.dataset.align = align;
    salvarNoLocalStorage();
  }

  function applyAlignUI(item) {
    const current = item.dataset.align || (
      item.classList.contains('align-left') ? 'left' :
      item.classList.contains('align-right') ? 'right' : 'center'
    );

    item.querySelectorAll('[data-align]').forEach(btn => {
      btn.classList.toggle('is-active', btn.dataset.align === current);
    });
  }

  function setupDragAndDrop() {
    conteudo.addEventListener('dragover', (e) => {
      e.preventDefault();
      e.dataTransfer.dropEffect = 'copy';
      conteudo.classList.add('drag-over');
      dragOverElement = getDragAfterElement(conteudo, e.clientY);
    });

    conteudo.addEventListener('dragleave', (e) => {
      if (!conteudo.contains(e.relatedTarget)) {
        conteudo.classList.remove('drag-over');
        dragOverElement = null;
      }
    });

    conteudo.addEventListener('drop', (e) => {
      e.preventDefault();
      conteudo.classList.remove('drag-over');
      const dt = e.dataTransfer;
      const files = dt.files;
      const text = dt.getData('text/plain');
      const afterElement = getDragAfterElement(conteudo, e.clientY);

      if (text && text.trim()) {
        const item = adicionarItem('texto', text);
        if (afterElement) {
          conteudo.insertBefore(item, afterElement.nextSibling);
        } else {
          conteudo.appendChild(item);
        }
      }

      if (files.length) {
        [...files].forEach(file => {
          processarArquivo(file, afterElement);
        });
      }
      salvarNoLocalStorage();
      atualizarNumerosSequenciais();
    });

    document.addEventListener('mousedown', (e) => {
      const item = e.target.closest('.item');
      if (item && !e.target.closest('.item-actions')) {
        item.draggable = true;
        item.addEventListener('dragstart', (e) => {
          e.dataTransfer.setData('text/plain', 'move');
          item.classList.add('dragging');
          isDragActive = true;
        });
        item.addEventListener('dragend', () => {
          item.classList.remove('dragging');
          item.draggable = false;
          isDragActive = false;
          document.querySelectorAll('.item').forEach(i => i.classList.remove('drag-over'));
          atualizarNumerosSequenciais();
        });
      }
    });

    document.addEventListener('dragover', (e) => {
      if (e.dataTransfer.types.includes('Files')) {
        e.preventDefault();
      }
    });

    document.addEventListener('drop', (e) => {
      if (e.dataTransfer.files.length > 0 && !conteudo.contains(e.target)) {
        e.preventDefault();
        [...e.dataTransfer.files].forEach(file => processarArquivo(file));
        atualizarNumerosSequenciais();
      }
    });
  }

  function getDragAfterElement(container, y) {
    const draggableElements = [...container.querySelectorAll('.item:not(.dragging)')];
    return draggableElements.reduce((closest, child) => {
      const box = child.getBoundingClientRect();
      const offset = y - box.top - box.height / 2;
      if (offset < 0 && offset > closest.offset) {
        return { offset: offset, element: child };
      } else {
        return closest;
      }
    }, { offset: Number.NEGATIVE_INFINITY }).element;
  }

  function adicionarItem(tipo, conteudoTexto = '') {
    // Remover empty state se existir
    const emptyState = conteudo.querySelector('.empty-holo-state');
    if (emptyState) {
      emptyState.remove();
    }

    let placeholder = '';
    if (tipo === 'imagem') placeholder = 'Imagem (clique para substituir)';
    else if (tipo === 'video') placeholder = 'Vídeo (clique para substituir)';
    else if (tipo === 'audio') placeholder = 'Áudio (clique para substituir)';
    else placeholder = conteudoTexto || 'Digite seu texto aqui...';

    const item = criarItemElemento(tipo, '', placeholder);
    
    if (dragOverElement && isDragActive) {
      conteudo.insertBefore(item, dragOverElement.nextSibling);
    } else {
      conteudo.appendChild(item);
    }
    
    scrollParaElemento(item);
    salvarNoLocalStorage();
    return item;
  }

  function adicionarDivisor() {
    const emptyState = conteudo.querySelector('.empty-holo-state');
    if (emptyState) {
        emptyState.remove();
    }

    const div = document.createElement('div');
    div.className = 'item item-divisor-container';

    const seq = document.createElement('span');
    seq.className = 'numero-sequencial';
    seq.textContent = '00';
    seq.title = 'Clique para reordenar';
    seq.addEventListener('click', () => ativarEdicaoSequencial(seq, div));
    div.appendChild(seq);

    // BOTÕES DE MOVER (subir/descer) - ADICIONADOS
    const acoes = document.createElement('div');
    acoes.className = 'item-actions';

    const btnCima = document.createElement('button');
    btnCima.className = 'btn-acao btn-mover-cima';
    btnCima.innerHTML = '↑';
    btnCima.title = 'Mover para cima';
    btnCima.addEventListener('click', (e) => {
        e.stopPropagation();
        moverItem(div, -1);
    });

    const btnBaixo = document.createElement('button');
    btnBaixo.className = 'btn-acao btn-mover-baixo';
    btnBaixo.innerHTML = '↓';
    btnBaixo.title = 'Mover para baixo';
    btnBaixo.addEventListener('click', (e) => {
        e.stopPropagation();
        moverItem(div, 1);
    });

    const btnExcluir = document.createElement('button');
    btnExcluir.className = 'btn-acao btn-excluir';
    btnExcluir.innerHTML = '×';
    btnExcluir.title = 'Excluir divisor';
    btnExcluir.addEventListener('click', (e) => {
        e.stopPropagation();
        itemParaExcluir = div;
        modalExcluir.style.display = 'flex';
    });

    acoes.appendChild(btnCima);
    acoes.appendChild(btnBaixo);
    acoes.appendChild(btnExcluir);
    div.appendChild(acoes);

    const divisor = document.createElement('hr');
    divisor.className = 'item-divisor';
    div.appendChild(divisor);
    
    if (dragOverElement && isDragActive) {
        conteudo.insertBefore(div, dragOverElement.nextSibling);
    } else {
        conteudo.appendChild(div);
    }
    
    salvarNoLocalStorage();
    atualizarNumerosSequenciais();
    
    // Scroll para o divisor
    setTimeout(() => {
        div.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }, 100);
  }

  function processarArquivo(file, afterElement = null) {
    const tipo = file.type;
    if (tipo.startsWith('image/') || tipo.startsWith('video/') || tipo.startsWith('audio/')) {
      const itemPlaceholder = criarPlaceholderItem(file.name);
      if (afterElement) {
        conteudo.insertBefore(itemPlaceholder, afterElement.nextSibling);
      } else {
        conteudo.appendChild(itemPlaceholder);
      }

      uploadArquivo(file)
        .then(url => {
          const tipoMime = tipo.startsWith('image/') ? 'imagem' : 
                          tipo.startsWith('video/') ? 'video' : 'audio';
          const itemReal = criarItemElemento(tipoMime, url);
          itemPlaceholder.replaceWith(itemReal);
          scrollParaElemento(itemReal);
          salvarNoLocalStorage();
          atualizarNumerosSequenciais();
        })
        .catch(err => {
          itemPlaceholder.querySelector('.item-texto').textContent = `❌ Erro: ${err.message || 'Falha'}`;
          salvarNoLocalStorage();
        });
    } else if (tipo === '' || tipo === 'text/plain') {
      const reader = new FileReader();
      reader.onload = e => {
        const item = adicionarItem('texto', e.target.result);
        if (afterElement) {
          conteudo.insertBefore(item, afterElement.nextSibling);
        }
        atualizarNumerosSequenciais();
      };
      reader.readAsText(file);
    }
  }

  function uploadArquivo(file) {
    return new Promise((resolve, reject) => {
      const formData = new FormData();
      formData.append('arquivo', file);
      const xhr = new XMLHttpRequest();
      xhr.open('POST', 'upload.php');
      xhr.onload = () => {
        if (xhr.status === 200) {
          try {
            const data = JSON.parse(xhr.responseText);
            if (data.sucesso) {
              resolve(data.url);
            } else {
              reject(new Error(data.erro || 'Erro desconhecido'));
            }
          } catch (e) {
            reject(new Error('Resposta inválida do servidor'));
          }
        } else {
          reject(new Error(`Erro HTTP ${xhr.status}`));
        }
      };
      xhr.onerror = () => reject(new Error('Falha na conexão'));
      xhr.send(formData);
    });
  }

  function criarPlaceholderItem(nome) {
    const div = document.createElement('div');
    div.className = 'item item-placeholder';
    const texto = document.createElement('div');
    texto.className = 'item-texto';
    texto.textContent = `Enviando: ${nome}...`;
    div.appendChild(texto);
    return div;
  }

  function criarItemElemento(tipo, url = '', placeholderTexto = '') {
    const div = document.createElement('div');
    div.className = 'item';

    const seq = document.createElement('span');
    seq.className = 'numero-sequencial';
    seq.textContent = '00';
    seq.title = 'Clique para reordenar';
    seq.addEventListener('click', () => ativarEdicaoSequencial(seq, div));
    div.appendChild(seq);

    // Botões de ação (movidos para cá para aparecer em todos os itens)
    const acoes = document.createElement('div');
    acoes.className = 'item-actions';

    const btnCima = document.createElement('button');
    btnCima.className = 'btn-acao btn-mover-cima';
    btnCima.innerHTML = '↑';
    btnCima.title = 'Mover para cima';
    btnCima.addEventListener('click', (e) => {
        e.stopPropagation();
        moverItem(div, -1);
    });

    const btnBaixo = document.createElement('button');
    btnBaixo.className = 'btn-acao btn-mover-baixo';
    btnBaixo.innerHTML = '↓';
    btnBaixo.title = 'Mover para baixo';
    btnBaixo.addEventListener('click', (e) => {
        e.stopPropagation();
        moverItem(div, 1);
    });

    const btnExcluir = document.createElement('button');
    btnExcluir.className = 'btn-acao btn-excluir';
    btnExcluir.innerHTML = '×';
    btnExcluir.title = 'Excluir item';
    btnExcluir.addEventListener('click', (e) => {
        e.stopPropagation();
        itemParaExcluir = div;
        modalExcluir.style.display = 'flex';
    });

    acoes.appendChild(btnCima);
    acoes.appendChild(btnBaixo);
    acoes.appendChild(btnExcluir);
    div.appendChild(acoes);


    // Container para conteúdo
    const conteudoContainer = document.createElement('div');
    conteudoContainer.className = 'item-content';

    let mediaHTML = '';
    let placeholder = placeholderTexto || 'Descreva este conteúdo...';

    if (tipo === 'imagem') {
      if (url) {
        mediaHTML = `<div class="media-container"><img src="${url}" alt="Imagem"></div>`;
        placeholder = 'Descreva esta imagem...';
      } else {
        mediaHTML = `<div class="placeholder-media" data-tipo="imagem">
                        <i class="fas fa-image" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <span>Clique para adicionar imagem</span>
                    </div>`;
        placeholder = 'Descreva esta imagem...';
      }
    } else if (tipo === 'video') {
      if (url) {
        mediaHTML = `<div class="media-container"><video controls src="${url}"></video></div>`;
        placeholder = 'Descreva este vídeo...';
      } else {
        mediaHTML = `<div class="placeholder-media" data-tipo="video">
                        <i class="fas fa-video" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <span>Clique para adicionar vídeo</span>
                    </div>`;
        placeholder = 'Descreva este vídeo...';
      }
    } else if (tipo === 'audio') {
      if (url) {
        mediaHTML = `<div class="media-container"><audio controls src="${url}"></audio></div>`;
        placeholder = 'Descreva este áudio...';
      } else {
        mediaHTML = `<div class="placeholder-media" data-tipo="audio">
                        <i class="fas fa-music" style="font-size: 3rem; margin-bottom: 1rem;"></i>
                        <span>Clique para adicionar áudio</span>
                    </div>`;
        placeholder = 'Descreva este áudio...';
      }
    }

    const textoDiv = document.createElement('div');
    textoDiv.contentEditable = true;
    textoDiv.className = 'item-texto';
    textoDiv.setAttribute('data-placeholder', placeholder);
    
    if (mediaHTML) conteudoContainer.insertAdjacentHTML('beforeend', mediaHTML);

    // ... dentro de criarItemElemento, após montar acoes / mediaHTML

    // Se este item tem mídia real (img/video/audio), adiciona controles de alinhamento
    const hasMedia = !!url && (tipo === 'imagem' || tipo === 'video' || tipo === 'audio');

    if (hasMedia) {
      // padrão: center
      div.dataset.align = div.dataset.align || 'center';
      div.classList.add('align-' + div.dataset.align);

      const mkAlignBtn = (align, label) => {
        const b = document.createElement('button');
        b.className = 'btn-acao';
        b.type = 'button';
        b.dataset.align = align;
        b.title = label;

        // use ícones se quiser (fa-align-left/center/right), senão texto simples
        b.innerHTML = align === 'left' ? '⟸' : align === 'center' ? '≡' : '⟹';

        b.addEventListener('click', (e) => {
          e.stopPropagation();
          setItemAlign(div, align);
          applyAlignUI(div);
        });
        return b;
      };

      // coloca antes do botão excluir (×) pra ficar “de edição”
      acoes.insertBefore(mkAlignBtn('left', 'Alinhar à esquerda'), btnExcluir);
      acoes.insertBefore(mkAlignBtn('center', 'Centralizar'), btnExcluir);
      acoes.insertBefore(mkAlignBtn('right', 'Alinhar à direita'), btnExcluir);

      applyAlignUI(div);
    }

    conteudoContainer.appendChild(textoDiv);
    div.appendChild(conteudoContainer);

    if (tipo === 'texto' && placeholderTexto) {
      textoDiv.textContent = placeholderTexto;
    } else {
      textoDiv.textContent = placeholder;
    }


    // Tornar placeholder clicável
    if (!url) {
        const placeholderEl = div.querySelector('.placeholder-media');
        if (placeholderEl) {
            placeholderEl.addEventListener('click', () => {
                const input = document.createElement('input');
                input.type = 'file';
                input.accept = tipo === 'imagem' ? 'image/*' :
                              tipo === 'video' ? 'video/*' : 'audio/*';
                input.onchange = function(e) {
                    const file = e.target.files[0];
                    if (file) {
                        // Usar a função corrigida
                        processarArquivoComUpload(file).then(() => {
                            // O placeholder já foi substituído na função
                        }).catch(err => {
                            console.error('Erro ao processar arquivo:', err);
                            alert('Erro ao carregar arquivo: ' + err.message);
                        });
                    }
                };
                input.click();
            });
        }
    }

    // Controles de zoom para mídia
    const mediaElement = div.querySelector('img, video');
    if (mediaElement) {
      const sizeControls = document.createElement('div');
      sizeControls.className = 'size-controls';

      const btnMenos = document.createElement('button');
      btnMenos.className = 'size-btn';
      btnMenos.textContent = '–';
      btnMenos.addEventListener('click', () => ajustarTamanho(div, -10));

      const btnMais = document.createElement('button');
      btnMais.className = 'size-btn';
      btnMais.textContent = '+';
      btnMais.addEventListener('click', () => ajustarTamanho(div, 10));

      const sizeValue = document.createElement('span');
      sizeValue.className = 'size-value';
      sizeValue.textContent = '100%';
      sizeValue.dataset.size = '100';

      sizeControls.appendChild(btnMenos);
      sizeControls.appendChild(sizeValue);
      sizeControls.appendChild(btnMais);
      div.appendChild(sizeControls);
    }

    // Eventos do texto
    textoDiv.addEventListener('focus', function () {
      if (this.textContent === this.getAttribute('data-placeholder')) {
        this.textContent = '';
      }
      textoAtivo = this;
      mostrarBarraFormatar(this);
    });

    textoDiv.addEventListener('blur', function () {
      if (this.textContent.trim() === '') {
        this.textContent = this.getAttribute('data-placeholder');
      }
    });

    textoDiv.addEventListener('input', salvarNoLocalStorage);

    return div;
  }

  function mostrarBarraFormatar(textoElement) {
    const rect = textoElement.getBoundingClientRect();
    barraFormatar.style.display = 'flex';
    barraFormatar.style.left = (rect.left + window.scrollX) + 'px';
    barraFormatar.style.top = (rect.top + window.scrollY - 40) + 'px';
  }

  function aplicarFormatacao(acao) {
    const sel = window.getSelection();
    if (sel.rangeCount === 0) return;

    if (acao === 'bold') {
      document.execCommand('bold', false, null);
    } else if (acao === 'italic') {
      document.execCommand('italic', false, null);
    } else if (acao === 'underline') {
      document.execCommand('underline', false, null);
    } else if (acao.startsWith('align')) {
      let align;
      if (acao === 'alignLeft') align = 'left';
      else if (acao === 'alignCenter') align = 'center';
      else if (acao === 'alignRight') align = 'right';
      document.execCommand('formatBlock', false, '<p>');
      document.execCommand('justify' + align.charAt(0).toUpperCase() + align.slice(1), false, null);
    } else if (acao === 'fontSizeUp') {
      let size = parseInt(window.getComputedStyle(textoAtivo).fontSize) || 16;
      size = Math.min(72, size + 2);
      textoAtivo.style.fontSize = size + 'px';
    } else if (acao === 'fontSizeDown') {
      let size = parseInt(window.getComputedStyle(textoAtivo).fontSize) || 16;
      size = Math.max(10, size - 2);
      textoAtivo.style.fontSize = size + 'px';
    }
  }

  function moverItem(item, direcao) {
    const irmaos = Array.from(conteudo.children);
    const index = irmaos.indexOf(item);
    
    if (direcao === -1 && index > 0) {
      conteudo.insertBefore(item, irmaos[index - 1]);
      salvarNoLocalStorage();
      atualizarNumerosSequenciais();
    } else if (direcao === 1 && index < irmaos.length - 1) {
      conteudo.insertBefore(item, irmaos[index + 1].nextSibling);
      salvarNoLocalStorage();
      atualizarNumerosSequenciais();
    }
  }

  function ajustarTamanho(item, delta) {
    const media = item.querySelector('img, video');
    const sizeValueEl = item.querySelector('.size-value');
    
    if (!media || !sizeValueEl) return;
    
    let size = parseInt(sizeValueEl.dataset.size) || 100;
    size = Math.max(30, Math.min(300, size + delta));
    
    sizeValueEl.dataset.size = size;
    sizeValueEl.textContent = size + '%';
    
    // Usa width, não transform
    media.style.width = size + '%';
    media.style.height = 'auto';
    
    salvarNoLocalStorage();
  }

  function scrollParaElemento(element) {
    setTimeout(() => {
      element.scrollIntoView({ behavior: 'smooth', block: 'center' });
      const texto = element.querySelector('.item-texto');
      if (texto && texto.textContent === texto.getAttribute('data-placeholder')) {
        texto.focus();
      }
    }, 100);
  }

  function salvarNoLocalStorage() {
    const dados = {
      titulo: titulo.innerHTML,
      corTitulo: corTitulo.value,
      tamanhoTitulo: tamanhoTitulo.value,
      conteudo: conteudo.innerHTML
    };
    localStorage.setItem('editor-datos', JSON.stringify(dados));
  }

  function carregarDoLocalStorage() {
    const dados = JSON.parse(localStorage.getItem('editor-datos'));
    if (dados) {
      titulo.innerHTML = dados.titulo;
      corTitulo.value = dados.corTitulo;
      tamanhoTitulo.value = dados.tamanhoTitulo;
      conteudo.innerHTML = dados.conteudo;

      titulo.style.color = dados.corTitulo;
      titulo.style.fontSize = dados.tamanhoTitulo + 'px';

      document.querySelectorAll('.item').forEach(item => {
        reaplicarEventosItem(item);
      });
      atualizarNumerosSequenciais();
    }
  }

  function reaplicarEventosItem(item) {
    const acoes = item.querySelector('.item-actions');
    if (acoes) {
      const btnCima = acoes.querySelector('.btn-mover-cima');
      const btnBaixo = acoes.querySelector('.btn-mover-baixo');
      const btnExcluir = acoes.querySelector('.btn-excluir');
      
      if (btnCima) {
        btnCima.onclick = () => moverItem(item, -1);
      }
      if (btnBaixo) {
        btnBaixo.onclick = () => moverItem(item, 1);
      }
      if (btnExcluir) {
        btnExcluir.onclick = () => {
          itemParaExcluir = item;
          modalExcluir.style.display = 'flex';
        };
      }
    }

    const textoDiv = item.querySelector('.item-texto');
    if (textoDiv) {
      const ph = textoDiv.getAttribute('data-placeholder') || 'Descreva este conteúdo...';
      textoDiv.onfocus = function () {
        if (this.textContent === ph) this.textContent = '';
        textoAtivo = this;
        mostrarBarraFormatar(this);
      };
      textoDiv.onblur = function () {
        if (this.textContent.trim() === '') this.textContent = ph;
      };
      textoDiv.oninput = salvarNoLocalStorage;
    }

    const sizeEl = item.querySelector('.size-value');
    if (sizeEl) {
      const size = parseInt(sizeEl.dataset.size);
      if (size) {
        const media = item.querySelector('img, video');
        if (media) {
          media.style.width = size + '%';
          media.style.height = 'auto';
        }
      }
    }

    const seq = item.querySelector('.numero-sequencial');
    if (seq && !seq._eventoAdicionado) {
      seq.addEventListener('click', () => ativarEdicaoSequencial(seq, item));
      seq._eventoAdicionado = true;
    }

    const placeholder = item.querySelector('.placeholder-media');
    if (placeholder) {
      const tipo = placeholder.dataset.tipo;
      placeholder.addEventListener('click', () => {
        const input = document.createElement('input');
        input.type = 'file';
        input.accept = tipo === 'imagem' ? 'image/*' :
                       tipo === 'video' ? 'video/*' : 'audio/*';
        input.onchange = function(e) {
          const file = e.target.files[0];
          if (file) {
            processarArquivo(file).then(url => {
              const novoItem = criarItemElemento(tipo, url);
              item.replaceWith(novoItem);
              scrollParaElemento(novoItem);
              salvarNoLocalStorage();
              atualizarNumerosSequenciais();
            });
          }
        };
        input.click();
      });
    }

    // Reaplicar alinhamento (se houver)
    if (item.dataset.align) {
      item.classList.remove('align-left', 'align-center', 'align-right');
      item.classList.add('align-' + item.dataset.align);
      applyAlignUI(item);
    }
  }

  function atualizarNumerosSequenciais() {
    const blocos = document.querySelectorAll('#conteudo > .item');
    blocos.forEach((bloco, idx) => {
      const seq = bloco.querySelector('.numero-sequencial');
      if (seq) {
        seq.textContent = String(idx + 1).padStart(2, '0');
      }
    });
  }

  function ativarEdicaoSequencial(span, item) {
    const totalItens = document.querySelectorAll('#conteudo > .item').length;
    const input = document.createElement('input');
    input.type = 'text';
    input.className = 'numero-input';
    input.value = span.textContent.replace(/^0+/, '');
    input.style.cssText = `
        width: 40px;
        height: 40px;
        text-align: center;
        font-size: 14px;
        font-weight: 700;
        border: 2px solid var(--primary);
        border-radius: 12px;
        background: white;
        color: var(--dark);
    `;

    span.replaceWith(input);
    input.focus();
    input.select();

    const finalizarEdicao = () => {
      let alvo = parseInt(input.value) || 1;
      alvo = Math.max(1, Math.min(totalItens, alvo));

      const novoSpan = document.createElement('span');
      novoSpan.className = 'numero-sequencial';
      novoSpan.textContent = String(alvo).padStart(2, '0');
      novoSpan.title = 'Clique para reordenar';
      novoSpan.addEventListener('click', () => ativarEdicaoSequencial(novoSpan, item));
      novoSpan._eventoAdicionado = true;
      input.replaceWith(novoSpan);

      const todosItens = Array.from(document.querySelectorAll('#conteudo > .item'));
      const indiceAtual = todosItens.indexOf(item);
      const indiceAlvo = alvo - 1;

      todosItens.splice(indiceAtual, 1);
      todosItens.splice(indiceAlvo, 0, item);

      conteudo.innerHTML = '';
      todosItens.forEach(el => conteudo.appendChild(el));

      atualizarNumerosSequenciais();
      salvarNoLocalStorage();
      reaplicarEventosItens();
    };

    input.addEventListener('blur', finalizarEdicao);
    input.addEventListener('keydown', (e) => {
      if (e.key === 'Enter') {
        finalizarEdicao();
      }
    });
  }

  function reaplicarEventosItens() {
    document.querySelectorAll('.item').forEach(item => {
      reaplicarEventosItem(item);
    });
  }

  // Função de visualização
  window.visualizarDocumento = function() {
    salvarNoLocalStorage();

    const tituloTexto = titulo.textContent || 'Documento sem título';
    const cloneConteudo = conteudo.cloneNode(true);

    cloneConteudo.querySelectorAll('.item-actions, .size-controls, .btn-excluir, .placeholder-media').forEach(el => el.remove());
    cloneConteudo.querySelectorAll('.item-texto').forEach(el => {
      el.removeAttribute('contenteditable');
      el.classList.add('view-texto');
      el.style.textAlign = 'center';
    });
    cloneConteudo.querySelectorAll('.media-container').forEach(el => {
      el.style.textAlign = 'center';
    });

    const blocos = cloneConteudo.querySelectorAll('.item');
    blocos.forEach((bloco, idx) => {
      const seq = bloco.querySelector('.numero-sequencial');
      if (seq) {
        seq.textContent = String(idx + 1).padStart(2, '0');
      }
    });

    const htmlVisualizacao = `
      <!DOCTYPE html>
      <html lang="pt-BR">
      <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Visualização: ${tituloTexto}</title>
        <style>
          body {
            font-family: 'Inter', sans-serif;
            background: var(--darker);
            color: var(--light);
            padding: 30px;
            max-width: 900px;
            margin: 0 auto;
          }
          h1 {
            text-align: center;
            font-size: 28px;
            margin-bottom: 30px;
            background: linear-gradient(90deg, var(--light), var(--primary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
          }
          .item {
            background: rgba(255, 255, 255, 0.05);
            padding: 20px;
            border-radius: 16px;
            border: 1px solid rgba(255, 255, 255, 0.1);
            margin-bottom: 24px;
          }
          .numero-sequencial {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            background: linear-gradient(135deg, #6366f1, #8b5cf6);
            color: white;
            border-radius: 10px;
            font-weight: 700;
            font-size: 14px;
            margin-right: 12px;
            margin-bottom: 10px;
          }
          .media-container {
            text-align: center;
            margin: 10px 0;
          }
          img, video, audio {
            max-width: 100%;
            border-radius: 12px;
          }
          .item-texto {
            font-size: 16px;
            line-height: 1.6;
            color: var(--light);
            text-align: center;
          }
          hr {
            height: 2px;
            background: linear-gradient(to right, transparent, var(--primary), transparent);
            border: none;
            margin: 20px 0;
          }
        </style>
      </head>
      <body>
        <h1>${tituloTexto}</h1>
        ${cloneConteudo.innerHTML}
      </body>
      </html>
    `;

    const modalVisualizar = document.getElementById('modal-visualizar');
    const conteudoVisualizacao = document.getElementById('conteudo-visualizacao');
    conteudoVisualizacao.innerHTML = htmlVisualizacao;
    modalVisualizar.style.display = 'flex';
  };
});