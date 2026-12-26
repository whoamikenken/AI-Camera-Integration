/**
 * Zero-dependency ISO/IEC 18004 QR Code Generator (Byte Mode, Versions 1–10)
 * Produces deterministic boolean module matrices and crisp SVG <path> geometry
 * for offline Telegram deep-link QR rendering (CSP-safe, no external network calls).
 */

const GF_EXP = new Uint8Array(512);
const GF_LOG = new Uint8Array(256);

(function initGaloisField() {
    let val = 1;
    for (let i = 0; i < 255; i += 1) {
        GF_EXP[i] = val;
        GF_LOG[val] = i;
        val <<= 1;
        if (val & 0x100) {
            val ^= 0x11d;
        }
    }
    for (let i = 255; i < 512; i += 1) {
        GF_EXP[i] = GF_EXP[i - 255];
    }
})();

function gfMul(a, b) {
    if (a === 0 || b === 0) return 0;
    return GF_EXP[GF_LOG[a] + GF_LOG[b]];
}

function buildRsGenerator(degree) {
    let poly = [1];
    for (let i = 0; i < degree; i += 1) {
        const next = new Array(poly.length + 1).fill(0);
        const factor = GF_EXP[i];
        for (let j = 0; j < poly.length; j += 1) {
            next[j] ^= poly[j];
            next[j + 1] ^= gfMul(poly[j], factor);
        }
        poly = next;
    }
    return poly;
}

function computeRsEcc(data, ecCount) {
    const gen = buildRsGenerator(ecCount);
    const work = new Uint8Array(data.length + ecCount);
    work.set(data);

    for (let i = 0; i < data.length; i += 1) {
        const coeff = work[i];
        if (coeff !== 0) {
            for (let j = 0; j < gen.length; j += 1) {
                work[i + j] ^= gfMul(gen[j], coeff);
            }
        }
    }

    return Array.from(work.slice(data.length));
}

// Version specs: [version, ecLevelBits, dataCodewords, ecPerBlock, g1Blocks, g1Data, g2Blocks, g2Data, remainderBits, alignmentCenters]
// ecLevelBits: M = 0 (00), L = 1 (01)
const VERSION_SPECS = [
    { version: 1, ecBits: 0, dataCw: 16, ecPerBlock: 10, g1Blocks: 1, g1Data: 16, g2Blocks: 0, g2Data: 0, remBits: 0, align: [] },
    { version: 2, ecBits: 0, dataCw: 28, ecPerBlock: 16, g1Blocks: 1, g1Data: 28, g2Blocks: 0, g2Data: 0, remBits: 7, align: [6, 18] },
    { version: 3, ecBits: 0, dataCw: 44, ecPerBlock: 26, g1Blocks: 1, g1Data: 44, g2Blocks: 0, g2Data: 0, remBits: 7, align: [6, 22] },
    { version: 4, ecBits: 0, dataCw: 64, ecPerBlock: 18, g1Blocks: 2, g1Data: 32, g2Blocks: 0, g2Data: 0, remBits: 7, align: [6, 26] },
    { version: 5, ecBits: 0, dataCw: 86, ecPerBlock: 24, g1Blocks: 2, g1Data: 43, g2Blocks: 0, g2Data: 0, remBits: 7, align: [6, 30] },
    { version: 6, ecBits: 0, dataCw: 108, ecPerBlock: 16, g1Blocks: 4, g1Data: 27, g2Blocks: 0, g2Data: 0, remBits: 7, align: [6, 34] },
    { version: 7, ecBits: 0, dataCw: 124, ecPerBlock: 18, g1Blocks: 4, g1Data: 31, g2Blocks: 0, g2Data: 0, remBits: 0, align: [6, 22, 38] },
    { version: 8, ecBits: 0, dataCw: 154, ecPerBlock: 22, g1Blocks: 2, g1Data: 38, g2Blocks: 2, g2Data: 39, remBits: 0, align: [6, 24, 42] },
    { version: 9, ecBits: 0, dataCw: 182, ecPerBlock: 22, g1Blocks: 3, g1Data: 36, g2Blocks: 2, g2Data: 37, remBits: 0, align: [6, 26, 46] },
    { version: 10, ecBits: 0, dataCw: 216, ecPerBlock: 26, g1Blocks: 4, g1Data: 43, g2Blocks: 1, g2Data: 44, remBits: 0, align: [6, 28, 50] },
    // Fallback to V10-L for longer URLs (up to 271 bytes)
    { version: 10, ecBits: 1, dataCw: 274, ecPerBlock: 18, g1Blocks: 2, g1Data: 68, g2Blocks: 2, g2Data: 69, remBits: 0, align: [6, 28, 50] },
];

function textToUtf8Bytes(text) {
    if (typeof TextEncoder !== 'undefined') {
        return Array.from(new TextEncoder().encode(text));
    }
    const encoded = unescape(encodeURIComponent(text));
    const bytes = [];
    for (let i = 0; i < encoded.length; i += 1) {
        bytes.push(encoded.charCodeAt(i) & 0xff);
    }
    return bytes;
}

function selectSpec(byteLength) {
    for (const spec of VERSION_SPECS) {
        const countBits = spec.version >= 10 ? 16 : 8;
        const maxBytes = Math.floor((spec.dataCw * 8 - 4 - countBits) / 8);
        if (byteLength <= maxBytes) {
            return spec;
        }
    }
    throw new RangeError(`QR input exceeds maximum supported byte capacity (${byteLength} bytes).`);
}

function buildCodewords(bytes, spec) {
    const bits = [];
    const pushBits = (value, length) => {
        for (let i = length - 1; i >= 0; i -= 1) {
            bits.push((value >>> i) & 1);
        }
    };

    // Byte mode (0100)
    pushBits(0b0100, 4);
    pushBits(bytes.length, spec.version >= 10 ? 16 : 8);
    for (const b of bytes) {
        pushBits(b, 8);
    }

    const capacityBits = spec.dataCw * 8;
    const terminatorLen = Math.min(4, capacityBits - bits.length);
    for (let i = 0; i < terminatorLen; i += 1) {
        bits.push(0);
    }

    while (bits.length % 8 !== 0) {
        bits.push(0);
    }

    const padBytes = [0xec, 0x11];
    let padIdx = 0;
    while (bits.length < capacityBits) {
        pushBits(padBytes[padIdx % 2], 8);
        padIdx += 1;
    }

    const dataCw = [];
    for (let i = 0; i < bits.length; i += 8) {
        let byteVal = 0;
        for (let j = 0; j < 8; j += 1) {
            byteVal = (byteVal << 1) | bits[i + j];
        }
        dataCw.push(byteVal);
    }

    // Split into blocks and generate RS ECC
    const blocks = [];
    let offset = 0;
    for (let i = 0; i < spec.g1Blocks; i += 1) {
        const slice = dataCw.slice(offset, offset + spec.g1Data);
        offset += spec.g1Data;
        blocks.push({ data: slice, ecc: computeRsEcc(slice, spec.ecPerBlock) });
    }
    for (let i = 0; i < spec.g2Blocks; i += 1) {
        const slice = dataCw.slice(offset, offset + spec.g2Data);
        offset += spec.g2Data;
        blocks.push({ data: slice, ecc: computeRsEcc(slice, spec.ecPerBlock) });
    }

    const interleaved = [];
    const maxDataLen = Math.max(spec.g1Data, spec.g2Data);
    for (let i = 0; i < maxDataLen; i += 1) {
        for (const blk of blocks) {
            if (i < blk.data.length) {
                interleaved.push(blk.data[i]);
            }
        }
    }
    for (let i = 0; i < spec.ecPerBlock; i += 1) {
        for (const blk of blocks) {
            interleaved.push(blk.ecc[i]);
        }
    }

    const allBits = [];
    for (const cw of interleaved) {
        for (let b = 7; b >= 0; b -= 1) {
            allBits.push((cw >>> b) & 1);
        }
    }
    for (let i = 0; i < spec.remBits; i += 1) {
        allBits.push(0);
    }

    return allBits;
}

function computeFormatBits(ecBits, mask) {
    const data = (ecBits << 3) | mask;
    let rem = data << 10;
    const poly = 0x537;
    for (let bit = 14; bit >= 10; bit -= 1) {
        if ((rem >>> bit) & 1) {
            rem ^= poly << (bit - 10);
        }
    }
    return ((data << 10) | rem) ^ 0x5412;
}

function computeVersionBits(version) {
    let rem = version << 12;
    const poly = 0x1f25;
    for (let bit = 17; bit >= 12; bit -= 1) {
        if ((rem >>> bit) & 1) {
            rem ^= poly << (bit - 12);
        }
    }
    return (version << 12) | rem;
}

function createEmptyGrid(size, fill = false) {
    return Array.from({ length: size }, () => new Array(size).fill(fill));
}

function placeFunctionPatterns(spec) {
    const size = 17 + 4 * spec.version;
    const modules = createEmptyGrid(size, false);
    const reserved = createEmptyGrid(size, false);

    const setFunc = (r, c, val) => {
        if (r >= 0 && r < size && c >= 0 && c < size) {
            modules[r][c] = Boolean(val);
            reserved[r][c] = true;
        }
    };

    const drawFinder = (top, left) => {
        for (let dr = -1; dr <= 7; dr += 1) {
            for (let dc = -1; dc <= 7; dc += 1) {
                const r = top + dr;
                const c = left + dc;
                if (r < 0 || r >= size || c < 0 || c >= size) continue;
                const isSeparator = dr === -1 || dr === 7 || dc === -1 || dc === 7;
                const isOuterBorder = dr === 0 || dr === 6 || dc === 0 || dc === 6;
                const isInnerCore = dr >= 2 && dr <= 4 && dc >= 2 && dc <= 4;
                setFunc(r, c, !isSeparator && (isOuterBorder || isInnerCore));
            }
        }
    };

    drawFinder(0, 0);
    drawFinder(0, size - 7);
    drawFinder(size - 7, 0);

    // Timing patterns
    for (let i = 8; i < size - 8; i += 1) {
        const dark = i % 2 === 0;
        setFunc(6, i, dark);
        setFunc(i, 6, dark);
    }

    // Alignment patterns
    if (spec.align.length > 0) {
        for (const cr of spec.align) {
            for (const cc of spec.align) {
                if (
                    (cr <= 8 && cc <= 8) ||
                    (cr <= 8 && cc >= size - 9) ||
                    (cr >= size - 9 && cc <= 8)
                ) {
                    continue;
                }
                for (let dr = -2; dr <= 2; dr += 1) {
                    for (let dc = -2; dc <= 2; dc += 1) {
                        const dark = Math.abs(dr) === 2 || Math.abs(dc) === 2 || (dr === 0 && dc === 0);
                        setFunc(cr + dr, cc + dc, dark);
                    }
                }
            }
        }
    }

    // Dark module
    setFunc(size - 8, 8, true);

    // Reserve format info coordinates
    for (let i = 0; i <= 8; i += 1) {
        if (i !== 6) {
            reserved[8][i] = true;
            reserved[i][8] = true;
        }
    }
    for (let i = 0; i < 8; i += 1) {
        reserved[8][size - 1 - i] = true;
        if (i < 7) {
            reserved[size - 1 - i][8] = true;
        }
    }

    // Version info for Version >= 7
    if (spec.version >= 7) {
        const vBits = computeVersionBits(spec.version);
        for (let k = 0; k < 18; k += 1) {
            const bit = ((vBits >>> k) & 1) === 1;
            const r = Math.floor(k / 3);
            const c = size - 11 + (k % 3);
            setFunc(r, c, bit);
            setFunc(c, r, bit);
        }
    }

    return { size, modules, reserved };
}

function applyFormatInfo(modules, size, ecBits, mask) {
    const fmt = computeFormatBits(ecBits, mask);
    const bitAt = (idx) => ((fmt >>> idx) & 1) === 1;

    // Top-left copy (MSB bit 14 -> LSB bit 0)
    for (let i = 0; i <= 5; i += 1) {
        modules[8][i] = bitAt(14 - i);
    }
    modules[8][7] = bitAt(8);
    modules[8][8] = bitAt(7);
    modules[7][8] = bitAt(6);
    for (let i = 0; i <= 5; i += 1) {
        modules[5 - i][8] = bitAt(5 - i);
    }

    // Second copy (bottom-left + top-right)
    for (let i = 0; i < 7; i += 1) {
        modules[size - 1 - i][8] = bitAt(14 - i);
    }
    for (let i = 0; i < 8; i += 1) {
        modules[8][size - 8 + i] = bitAt(7 - i);
    }
}

function maskCondition(mask, r, c) {
    switch (mask) {
        case 0: return (r + c) % 2 === 0;
        case 1: return r % 2 === 0;
        case 2: return c % 3 === 0;
        case 3: return (r + c) % 3 === 0;
        case 4: return (Math.floor(r / 2) + Math.floor(c / 3)) % 2 === 0;
        case 5: return ((r * c) % 2) + ((r * c) % 3) === 0;
        case 6: return (((r * c) % 2) + ((r * c) % 3)) % 2 === 0;
        case 7: return (((r + c) % 2) + ((r * c) % 3)) % 2 === 0;
        default: return false;
    }
}

function placeDataAndMask(baseModules, reserved, size, dataBits, ecBits, mask) {
    const modules = baseModules.map((row) => row.slice());

    let bitIdx = 0;
    let dir = -1;
    for (let col = size - 1; col >= 1; col -= 2) {
        if (col === 6) {
            col -= 1;
        }
        for (let step = 0; step < size; step += 1) {
            const r = dir === -1 ? size - 1 - step : step;
            for (let dc = 0; dc < 2; dc += 1) {
                const c = col - dc;
                if (!reserved[r][c]) {
                    const bit = bitIdx < dataBits.length ? dataBits[bitIdx] === 1 : false;
                    bitIdx += 1;
                    modules[r][c] = maskCondition(mask, r, c) ? !bit : bit;
                }
            }
        }
        dir = -dir;
    }

    applyFormatInfo(modules, size, ecBits, mask);
    return modules;
}

function evaluatePenalty(modules, size) {
    let penalty = 0;

    // N1: 5+ consecutive same-color modules in rows/cols
    for (let r = 0; r < size; r += 1) {
        let rowRun = 1;
        let colRun = 1;
        for (let i = 1; i < size; i += 1) {
            if (modules[r][i] === modules[r][i - 1]) {
                rowRun += 1;
            } else {
                if (rowRun >= 5) penalty += 3 + (rowRun - 5);
                rowRun = 1;
            }
            if (modules[i][r] === modules[i - 1][r]) {
                colRun += 1;
            } else {
                if (colRun >= 5) penalty += 3 + (colRun - 5);
                colRun = 1;
            }
        }
        if (rowRun >= 5) penalty += 3 + (rowRun - 5);
        if (colRun >= 5) penalty += 3 + (colRun - 5);
    }

    // N2: 2x2 same-color blocks
    for (let r = 0; r < size - 1; r += 1) {
        for (let c = 0; c < size - 1; c += 1) {
            const val = modules[r][c];
            if (val === modules[r][c + 1] && val === modules[r + 1][c] && val === modules[r + 1][c + 1]) {
                penalty += 3;
            }
        }
    }

    // N3: 1:1:3:1:1 finder-like patterns
    const matchFinderRun = (line) => {
        let hits = 0;
        for (let i = 0; i <= line.length - 11; i += 1) {
            const p1 =
                line[i] && !line[i + 1] && line[i + 2] && line[i + 3] && line[i + 4] && !line[i + 5] && line[i + 6] &&
                !line[i + 7] && !line[i + 8] && !line[i + 9] && !line[i + 10];
            const p2 =
                !line[i] && !line[i + 1] && !line[i + 2] && !line[i + 3] &&
                line[i + 4] && !line[i + 5] && line[i + 6] && line[i + 7] && line[i + 8] && !line[i + 9] && line[i + 10];
            if (p1 || p2) {
                hits += 1;
            }
        }
        return hits * 40;
    };

    for (let r = 0; r < size; r += 1) {
        penalty += matchFinderRun(modules[r]);
        const colArr = [];
        for (let c = 0; c < size; c += 1) {
            colArr.push(modules[c][r]);
        }
        penalty += matchFinderRun(colArr);
    }

    // N4: dark module balance
    let darkCount = 0;
    for (let r = 0; r < size; r += 1) {
        for (let c = 0; c < size; c += 1) {
            if (modules[r][c]) darkCount += 1;
        }
    }
    const darkPercent = (darkCount * 100) / (size * size);
    const prev5 = Math.floor(darkPercent / 5) * 5;
    const next5 = prev5 + 5;
    penalty += Math.min(Math.abs(prev5 - 50) / 5, Math.abs(next5 - 50) / 5) * 10;

    return penalty;
}

export function qrMatrixToPath(modules) {
    const size = modules.length;
    if (size === 0) return '';

    const segments = [];
    for (let r = 0; r < size; r += 1) {
        let c = 0;
        while (c < size) {
            if (!modules[r][c]) {
                c += 1;
                continue;
            }
            const startC = c;
            while (c < size && modules[r][c]) {
                c += 1;
            }
            const runWidth = c - startC;
            segments.push(`M${startC} ${r}h${runWidth}v1h-${runWidth}z`);
        }
    }
    return segments.join('');
}

/**
 * Encode text into a QR matrix and compact SVG path.
 * @param {string} text
 * @returns {{ size: number, modules: boolean[][], path: string }}
 */
export function encodeQrMatrix(text) {
    if (typeof text !== 'string' || text.length === 0) {
        return { size: 0, modules: [], path: '' };
    }

    const bytes = textToUtf8Bytes(text);
    const spec = selectSpec(bytes.length);
    const dataBits = buildCodewords(bytes, spec);
    const { size, modules: baseModules, reserved } = placeFunctionPatterns(spec);

    let bestModules = null;
    let bestPenalty = Infinity;

    for (let mask = 0; mask < 8; mask += 1) {
        const candidate = placeDataAndMask(baseModules, reserved, size, dataBits, spec.ecBits, mask);
        const penalty = evaluatePenalty(candidate, size);
        if (penalty < bestPenalty) {
            bestPenalty = penalty;
            bestModules = candidate;
        }
    }

    return {
        size,
        modules: bestModules,
        path: qrMatrixToPath(bestModules),
    };
}

/**
 * Generate a standalone QR SVG string with a white quiet zone.
 * @param {string} text
 * @param {{ margin?: number, darkColor?: string, lightColor?: string, sizePx?: number }} [options]
 * @returns {string}
 */
export function generateQrSvg(text, options = {}) {
    const {
        margin = 4,
        darkColor = '#0f172a',
        lightColor = '#ffffff',
        sizePx = 160,
    } = options;

    const { size, path } = encodeQrMatrix(text);
    if (!size || !path) {
        return '';
    }

    const viewSize = size + margin * 2;
    return [
        `<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ${viewSize} ${viewSize}" width="${sizePx}" height="${sizePx}" shape-rendering="crispEdges" role="img" aria-label="QR Code">`,
        `<rect width="${viewSize}" height="${viewSize}" fill="${lightColor}" />`,
        `<path d="${path}" transform="translate(${margin}, ${margin})" fill="${darkColor}" />`,
        '</svg>',
    ].join('');
}

export default {
    encodeQrMatrix,
    generateQrSvg,
    qrMatrixToPath,
};
