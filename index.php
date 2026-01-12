<!DOCTYPE html>
<html lang="ja">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>なぞってボカシ（ズーム対応）</title>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/stackblur-canvas/2.5.0/stackblur.min.js"></script>
    <style>
        * {
            box-sizing: border-box;
            touch-action: none;
        }

        body {
            margin: 0;
            padding: 0;
            background-color: #222;
            color: white;
            font-family: -apple-system, sans-serif;
            display: flex;
            flex-direction: column;
            height: 100vh;
            overflow: hidden;
        }

        /* --- ヘッダー --- */
        header {
            height: 60px;
            background-color: #333;
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 0 15px;
            z-index: 100;
            box-shadow: 0 2px 5px rgba(0, 0, 0, 0.3);
        }

        h1 {
            font-size: 16px;
            margin: 0;
            color: #ccc;
            font-weight: normal;
        }

        .btn {
            padding: 8px 16px;
            border-radius: 20px;
            border: none;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        .btn-save {
            background-color: #34c759;
            color: white;
        }

        .btn-reset {
            background-color: #8e8e93;
            color: white;
        }

        /* --- メインエリア --- */
        #main-area {
            flex: 1;
            position: relative;
            background-color: #1a1a1a;
            overflow: hidden;
            /* はみ出し防止 */
            display: flex;
            justify-content: center;
            align-items: center;
        }

        /* キャンバスのラッパー（これを動かす） */
        #canvas-wrapper {
            transform-origin: center center;
            will-change: transform;
            /* パフォーマンス向上 */
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.5);
            /* 初期状態では中央配置 */
            display: flex;
            justify-content: center;
            align-items: center;
        }

        canvas {
            display: block;
            /* width/heightはJSで制御するためCSSでは指定しない */
        }

        #placeholder-text {
            color: #555;
            position: absolute;
            pointer-events: none;
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        /* --- フッター --- */
        footer {
            background-color: #333;
            padding: 5px;
            padding-bottom: env(safe-area-inset-bottom);
            border-top: 1px solid #444;
            display: flex;
            flex-direction: column;
            gap: 6px;
            z-index: 100;
            padding-bottom: 90px;
        }

        .control-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        label.file-btn {
            background-color: #007aff;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            font-size: 14px;
            font-weight: bold;
            cursor: pointer;
        }

        input[type="file"] {
            display: none;
        }

        input[type="range"] {
            width: 60%;
            accent-color: #007aff;
        }

        .brush-label {
            font-size: 12px;
            color: #aaa;
        }

        /* 操作ガイド */
        .guide-text {
            text-align: center;
            font-size: 11px;
            color: #888;
            margin-top: -5px;
        }
    </style>
</head>

<body>

    <header>
        <button class="btn btn-reset" onclick="resetCanvas()">リセット</button>
        <h1>画像加工</h1>
        <button class="btn btn-save" onclick="downloadImage()">保存</button>
    </header>

    <div id="main-area">
        <div id="placeholder-text">画像を下のボタンから選択</div>
        <div id="canvas-wrapper">
            <canvas id="mainCanvas"></canvas>
        </div>
    </div>

    <footer>
        <div class="guide-text">1本指：ボカシ / 2本指：移動・拡大</div>
        <div class="control-row">
            <label class="file-btn">
                画像を選択
                <input type="file" id="upload" accept="image/*">
            </label>
            <div style="text-align: right; width: 60%;">
                <div class="brush-label">ブラシの太さ</div>
                <input type="range" id="brushSize" min="20" max="150" value="50">
            </div>
        </div>
    </footer>

    <script>
        const canvas = document.getElementById('mainCanvas');
        const ctx = canvas.getContext('2d');
        const wrapper = document.getElementById('canvas-wrapper');
        const upload = document.getElementById('upload');
        const brushSizeInput = document.getElementById('brushSize');
        const placeholder = document.getElementById('placeholder-text');

        let originalImg = new Image();
        let blurredCanvas = document.createElement('canvas');
        let blurredCtx = blurredCanvas.getContext('2d');

        // --- ズーム・移動管理用の変数 ---
        let scale = 1;
        let pX = 0;
        let pY = 0;

        // 操作中の保持用
        let startScale = 1;
        let startX = 0;
        let startY = 0;
        let startDist = 0;
        let isDrag = false;

        // アップロード処理
        upload.addEventListener('change', (e) => {
            const file = e.target.files[0];
            if (!file) return;
            const reader = new FileReader();
            reader.onload = (event) => {
                originalImg.src = event.target.result;
                originalImg.onload = () => {
                    placeholder.style.display = 'none';
                    initCanvas();
                }
            };
            reader.readAsDataURL(file);
        });

        function initCanvas() {
            // リセット
            scale = 1;
            pX = 0;
            pY = 0;
            updateTransform();

            // 画面サイズに合わせて縮小表示するための最大幅・高さを計算
            const areaWidth = document.getElementById('main-area').clientWidth;
            const areaHeight = document.getElementById('main-area').clientHeight;

            // 画像本来のサイズ
            canvas.width = originalImg.width;
            canvas.height = originalImg.height;
            blurredCanvas.width = originalImg.width;
            blurredCanvas.height = originalImg.height;

            // 初期表示：画面に収まるようにCSSでサイズ調整
            // ここではtransformを使うので、width/height styleは固定せず、
            // canvas-wrapperのスケールで調整するアプローチもあるが、
            // 画質維持のためcanvas自体は等倍、初期scaleを小さくする

            const scaleW = (areaWidth - 40) / originalImg.width;
            const scaleH = (areaHeight - 40) / originalImg.height;
            const initScale = Math.min(scaleW, scaleH, 1); // 1倍以上にはしない

            scale = initScale;
            updateTransform();

            // 描画
            ctx.drawImage(originalImg, 0, 0);
            blurredCtx.drawImage(originalImg, 0, 0);

            try {
                StackBlur.canvasRGBA(blurredCanvas, 0, 0, blurredCanvas.width, blurredCanvas.height, 40);
            } catch (e) {
                alert('処理エラー');
            }
        }

        // --- タッチイベントの振り分け（重要） ---

        // 2点間の距離を計算
        function getDistance(t1, t2) {
            return Math.sqrt(Math.pow(t2.clientX - t1.clientX, 2) + Math.pow(t2.clientY - t1.clientY, 2));
        }

        // 2点間の中心座標
        function getMidpoint(t1, t2) {
            return {
                x: (t1.clientX + t2.clientX) / 2,
                y: (t1.clientY + t2.clientY) / 2
            };
        }

        canvas.addEventListener('touchstart', (e) => {
            if (!originalImg.src) return;
            e.preventDefault(); // ブラウザ標準の動作をブロック

            if (e.touches.length === 1) {
                // 1本指 -> お絵かき開始
                isDrag = false;
                startDrawing(e.touches[0]);
            } else if (e.touches.length === 2) {
                // 2本指 -> ズーム・移動開始
                isDrag = true;
                startDist = getDistance(e.touches[0], e.touches[1]);
                const mid = getMidpoint(e.touches[0], e.touches[1]);
                startX = mid.x - pX;
                startY = mid.y - pY;
                startScale = scale;
            }
        }, {
            passive: false
        });

        canvas.addEventListener('touchmove', (e) => {
            if (!originalImg.src) return;
            e.preventDefault();

            if (e.touches.length === 1 && !isDrag) {
                // 1本指 -> お絵かき継続
                keepDrawing(e.touches[0]);
            } else if (e.touches.length === 2) {
                // 2本指 -> ズーム・移動計算
                isDrag = true; // 念のため

                // 拡大率の更新
                const newDist = getDistance(e.touches[0], e.touches[1]);
                if (startDist > 0) {
                    scale = startScale * (newDist / startDist);
                }

                // 位置の更新
                const mid = getMidpoint(e.touches[0], e.touches[1]);
                pX = mid.x - startX;
                pY = mid.y - startY;

                updateTransform();
            }
        }, {
            passive: false
        });

        canvas.addEventListener('touchend', (e) => {
            // 指が離れたらリセットなどは特になし（状態維持）
            // 最後の指が離れた時にお絵かきモードも終了
            if (e.touches.length === 0) {
                isDrag = false;
            }
        });

        // マウス対応（PC用：ホイールで拡大、ドラッグで移動、左クリックで描画）
        // ※今回はスマホ優先のためシンプルに実装
        let isMouseDown = false;
        canvas.addEventListener('mousedown', (e) => {
            isMouseDown = true;
            startDrawing(e);
        });
        canvas.addEventListener('mousemove', (e) => {
            if (isMouseDown) keepDrawing(e);
        });
        window.addEventListener('mouseup', () => isMouseDown = false);


        // --- 描画処理 ---

        function updateTransform() {
            wrapper.style.transform = `translate(${pX}px, ${pY}px) scale(${scale})`;
        }

        // 座標計算：CSSの拡大縮小・移動を考慮して逆算する
        function getPos(clientX, clientY) {
            const rect = canvas.getBoundingClientRect();
            // getBoundingClientRectはCSS transform適用後のサイズ・位置を返すので便利

            const scaleX = canvas.width / rect.width;
            const scaleY = canvas.height / rect.height;

            return {
                x: (clientX - rect.left) * scaleX,
                y: (clientY - rect.top) * scaleY
            };
        }

        function drawBlur(x, y) {
            const size = parseInt(brushSizeInput.value);
            ctx.save();
            ctx.beginPath();
            ctx.arc(x, y, size / 2, 0, Math.PI * 2);
            ctx.clip();
            ctx.drawImage(blurredCanvas, 0, 0);
            ctx.restore();
        }

        function startDrawing(touch) {
            const pos = getPos(touch.clientX, touch.clientY);
            drawBlur(pos.x, pos.y);
        }

        function keepDrawing(touch) {
            const pos = getPos(touch.clientX, touch.clientY);
            drawBlur(pos.x, pos.y);
        }


        // --- その他 ---
        function resetCanvas() {
            if (originalImg.src) {
                ctx.drawImage(originalImg, 0, 0);
                // 位置もリセットするなら以下を有効化
                // initCanvas();
            }
        }

        function downloadImage() {
            if (!originalImg.src) return;
            const link = document.createElement('a');
            link.download = 'blurred_' + new Date().getTime() + '.png';
            link.href = canvas.toDataURL('image/png');
            link.click();
        }
    </script>
</body>

</html>