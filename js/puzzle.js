"use strict";

class SlidingPuzzle {

    constructor(size = 4) {

        this.allowedSizes = [3, 4, 6, 8, 10];

        this.validateSize(size);

        this.size = size;
        this.board = this.createSolvedBoard();
        this.moves = 0;
    }

    validateSize(size) {

        if (!this.allowedSizes.includes(size)) {
            throw new Error("Invalid puzzle size.");
        }
    }

    createSolvedBoard() {

        const board = [];

        for (let i = 1; i < this.size * this.size; i++) {
            board.push(i);
        }

        board.push(0);

        return board;
    }

    setSize(size) {

        this.validateSize(size);

        this.size = size;
        this.board = this.createSolvedBoard();
        this.moves = 0;
    }

    getBlankIndex() {

        return this.board.indexOf(0);
    }

    getRow(index) {

        return Math.floor(index / this.size);
    }

    getColumn(index) {

        return index % this.size;
    }

    isAdjacent(first, second) {

        const total = this.size * this.size;

        if (
            !Number.isInteger(first) ||
            !Number.isInteger(second) ||
            first < 0 ||
            second < 0 ||
            first >= total ||
            second >= total
        ) {
            return false;
        }

        const rowDifference = Math.abs(
            this.getRow(first) - this.getRow(second)
        );

        const columnDifference = Math.abs(
            this.getColumn(first) -
            this.getColumn(second)
        );

        return rowDifference + columnDifference === 1;
    }

    canMove(index) {

        return this.isAdjacent(
            index,
            this.getBlankIndex()
        );
    }

    getMovableTiles() {

        const movable = [];

        for (let i = 0; i < this.board.length; i++) {

            if (this.canMove(i)) {
                movable.push(i);
            }
        }

        return movable;
    }

    move(index, countMove = true) {

        if (!this.canMove(index)) {
            return false;
        }

        const blank = this.getBlankIndex();

        this.board[blank] = this.board[index];

        this.board[index] = 0;

        if (countMove) {
            this.moves++;
        }

        return true;
    }

    shuffle(difficulty = "normal") {

        const multipliers = {
            easy: 5,
            normal: 12,
            hard: 20
        };

        if (!Object.hasOwn(multipliers, difficulty)) {
            throw new Error("Invalid difficulty.");
        }

        this.board = this.createSolvedBoard();

        this.moves = 0;

        const steps =
            this.size *
            this.size *
            multipliers[difficulty];

        let previousBlank = -1;

        for (let i = 0; i < steps; i++) {

            const blank = this.getBlankIndex();

            let candidates = this.getMovableTiles()
                .filter(index => index !== previousBlank);

            if (candidates.length === 0) {
                candidates = this.getMovableTiles();
            }

            const selected = candidates[
                Math.floor(
                    Math.random() * candidates.length
                )
            ];

            this.move(selected, false);

            previousBlank = blank;
        }

        if (this.isSolved()) {

            const candidates = this.getMovableTiles();

            this.move(candidates[0], false);
        }

        this.moves = 0;

        return this.getBoard();
    }

    isSolved() {

        const solved = this.createSolvedBoard();

        return this.board.every(
            (value, index) => value === solved[index]
        );
    }

    validateBoard(board) {

        const total = this.size * this.size;

        if (
            !Array.isArray(board) ||
            board.length !== total
        ) {
            return false;
        }

        for (let i = 0; i < total; i++) {

            const value = board[i];

            if (
                !Number.isInteger(value) ||
                value < 0 ||
                value >= total
            ) {
                return false;
            }
        }

        return new Set(board).size === total;
    }

    isSolvable(board = this.board) {

        if (!this.validateBoard(board)) {
            return false;
        }

        const tiles = board.filter(value => value !== 0);

        let inversions = 0;

        for (let i = 0; i < tiles.length; i++) {

            for (let j = i + 1; j < tiles.length; j++) {

                if (tiles[i] > tiles[j]) {
                    inversions++;
                }
            }
        }

        if (this.size % 2 !== 0) {
            return inversions % 2 === 0;
        }

        const blankIndex = board.indexOf(0);

        const blankRowFromBottom =
            this.size -
            Math.floor(blankIndex / this.size);

        return (
            inversions + blankRowFromBottom
        ) % 2 === 1;
    }

    loadBoard(board, moves = 0) {

        if (
            !this.validateBoard(board) ||
            !this.isSolvable(board)
        ) {
            throw new Error("Invalid or unsolvable board.");
        }

        if (!Number.isInteger(moves) || moves < 0) {
            throw new Error("Invalid move count.");
        }

        this.board = [...board];

        this.moves = moves;
    }

    getBoard() {

        return [...this.board];
    }

    getMoves() {

        return this.moves;
    }

    getState() {

        return {
            size: this.size,
            board: this.getBoard(),
            moves: this.moves,
            solved: this.isSolved(),
            blankIndex: this.getBlankIndex()
        };
    }
}

window.SlidingPuzzle = SlidingPuzzle;